<?php

use PHPUnit\Framework\TestCase;

/**
 * FetchItGuard: the built-in protection against spam that every submission
 * passes before FormIt or the processing snippet runs.
 */
class GuardTest extends TestCase
{
    const ACTION = '0123456789abcdef0123456789abcdef';
    const OTHER = 'fedcba9876543210fedcba9876543210';

    /** @var modX */
    private $modx;

    /** @var FetchIt */
    private $fetchit;

    /** @var int */
    private $now = 1700000000;

    /** @var array */
    private $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        $this->modx = new modX();
        $this->modx->options['fetchit.protection'] = true;
        $this->modx->options['fetchit.protection.min_time'] = 3;
        $this->fetchit = $this->fetchit();
        $_POST = [];
        $_REQUEST = [];
        $_FILES = [];
        $handled = new ReflectionProperty(FetchIt::class, 'handled');
        if (PHP_VERSION_ID < 80100) {
            $handled->setAccessible(true);
        }
        $handled->setValue(null, []);
    }

    protected function tearDown(): void
    {
        if ($this->modx->pdo !== null) {
            (new FetchItDbStore($this->modx, function () {}))->uninstall();
        }
        $this->modx->removeCache();
        $_POST = [];
        $_REQUEST = [];
        $_FILES = [];
        $_SERVER = $this->server;
    }

    private function fetchit()
    {
        $fetchit = new FetchIt($this->modx);
        $fetchit->guard()->setClock(function () {
            return $this->now;
        });

        return $fetchit;
    }

    private function guard()
    {
        return $this->fetchit->guard();
    }

    private function token($action = self::ACTION)
    {
        return $this->guard()->issue($action);
    }

    /**
     * A submission of the form with $token (a new one by default), $seconds
     * after the page was rendered.
     */
    private function submit(array $fields = [], $seconds = 10, $token = null, $action = self::ACTION)
    {
        if ($token === null) {
            $token = $this->token();
        }
        $this->now += $seconds;
        $post = array_merge([FetchItGuard::TOKEN => $token, $this->guard()->trapName() => ''], $fields);
        $_POST = $_REQUEST = $post;

        return $this->guard()->check($action, $post);
    }

    private function assertRefused($reason, $message, $result)
    {
        $this->assertNotNull($result, 'The submission passed');
        $this->assertSame('error', $result['status']);
        $this->assertSame($message, $result['message']);
        $this->assertSame($reason, $this->guard()->reason());
    }

    private function parts($token)
    {
        return explode('.', $token);
    }

    private function assertLogged($needle)
    {
        foreach (array_column($this->modx->logged, 1) as $message) {
            if (strpos($message, $needle) !== false) {
                $this->addToAssertionCount(1);

                return;
            }
        }
        $this->fail("Nothing logged about \"{$needle}\": " . json_encode(array_column($this->modx->logged, 1)));
    }

    // ------------------------------------------------------------ the markup

    public function testFormsGetATokenAndATrap()
    {
        $html = $this->fetchit->prepareForm('<form class="f"><input name="email"></form>', self::ACTION);

        $this->assertMatchesRegularExpression('#<input type="hidden" name="fetchit_token" value="01234567\.\d+\.[0-9a-f]{16}\.[0-9a-f]{64}">#', $html);
        $this->assertStringContainsString('name="' . $this->guard()->trapName() . '"', $html);
        $this->assertStringContainsString('autocomplete="off"', $html);
        $this->assertStringContainsString('tabindex="-1"', $html);
        $this->assertStringContainsString('aria-hidden="true"', $html);
    }

    public function testTheTrapIsHiddenWithoutInlineStyles()
    {
        $html = $this->fetchit->prepareForm('<form></form>', self::ACTION);

        // "hidden" is for a Content-Security-Policy that blocks the style; where
        // it does not, the style moves the trap off the page instead.
        $this->assertMatchesRegularExpression('#<div hidden style="display:block!important;position:absolute!important;left:-10000px!important;[^"]*" aria-hidden="true"><label>[^<]* <input type="text" name="' . $this->guard()->trapName() . '"#', $html);
    }

    public function testTheTrapNameIsNotRecognisableForAutofill()
    {
        $name = $this->guard()->trapName();

        $this->assertMatchesRegularExpression('/^fetchit_[0-9a-f]{8}$/', $name);
        $this->modx->options['fetchit.protection.secret'] = 'another site';
        $this->assertNotSame($name, $this->fetchit()->guard()->trapName(), 'Each installation has its own');
    }

    public function testEveryFormGetsItsOwnToken()
    {
        $html = $this->fetchit->prepareForm('<form></form><form></form>', self::ACTION);

        preg_match_all('#name="fetchit_token" value="([^"]+)"#', $html, $tokens);
        $this->assertCount(2, array_unique($tokens[1]));
    }

    public function testOnlyTheSystemSettingTurnsTheProtectionOff()
    {
        // A snippet call cannot turn it off: action.php would still refuse.
        $fetchit = new FetchIt($this->modx, ['fetchit.protection' => false]);
        $this->assertStringContainsString('fetchit_token', $fetchit->prepareForm('<form></form>', self::ACTION));

        $this->modx->options['fetchit.protection'] = false;
        $this->assertStringNotContainsString('fetchit_token', $this->fetchit()->prepareForm('<form></form>', self::ACTION));
    }

    // ------------------------------------------------------------- the token

    public function testAValidSubmissionPassesWithoutServiceFields()
    {
        $this->assertNull($this->submit(['email' => 'a@b.c']));

        // FormIt reads $_POST itself; the token must not reach the e-mails.
        $this->assertSame(['email' => 'a@b.c'], $_POST);
        $this->assertSame(['email' => 'a@b.c'], $_REQUEST);
    }

    public function testMissingTokenIsRefusedWithoutANextToken()
    {
        // Otherwise action.php would hand a valid token to any POST.
        $_POST = $post = ['email' => 'a@b.c'];

        $this->assertRefused('token', 'fetchit_err_token', $this->guard()->check(self::ACTION, $post));
        $this->assertNull($this->guard()->nextToken());
    }

    public function testBadSignatureIsRefusedWithoutANextToken()
    {
        list($form, $time, $nonce) = $this->parts($this->token());

        $result = $this->submit([], 10, "{$form}.{$time}.{$nonce}." . str_repeat('a', 64));

        $this->assertRefused('token', 'fetchit_err_token', $result);
        $this->assertNull($this->guard()->nextToken());
    }

    public function testTheSignatureCoversTheTime()
    {
        list($form, $time, $nonce, $signature) = $this->parts($this->token());

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $form . '.' . ($time - 60) . ".{$nonce}.{$signature}"));
    }

    public function testTheSignatureCoversTheNonce()
    {
        // A new nonce on an old signature would make a token reusable.
        list($form, $time, , $signature) = $this->parts($this->token());

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, "{$form}.{$time}." . bin2hex(random_bytes(8)) . ".{$signature}"));
    }

    public function testTokenOfAnotherFormIsRefused()
    {
        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $this->token(self::OTHER)));
    }

    public function testATokenWorksOnce()
    {
        $token = $this->token();
        $this->assertNull($this->submit([], 10, $token));

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $token));
    }

    public function testTheUsedMarkSurvivesClearingTheCache()
    {
        $token = $this->token();
        $this->assertNull($this->submit([], 10, $token));

        // "Clear cache" empties the cache partitions, not core/cache/fetchit.
        $this->modx->cacheManager->items = [];

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $token));
    }

    public function testAnUnwritableMarkRefusesAndLogs()
    {
        // Fail closed: a token that cannot be marked could be used again.
        file_put_contents($this->modx->getCachePath() . 'fetchit', 'a file where the directory should be');

        $this->assertRefused('store', 'fetchit_err_store', $this->submit());
        $this->assertLogged('forms are refused until it is writable');
    }

    public function testExpiredTokenIsRefusedWithATokenToSendAtOnce()
    {
        $this->modx->options['fetchit.protection.token_ttl'] = 3600;

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 3601));

        // The visitor took long enough: the next try is not "too fast".
        $this->assertNull($this->submit([], 0, $this->guard()->nextToken()));
    }

    public function testTtlZeroMeansThirtyDays()
    {
        $this->modx->options['fetchit.protection.token_ttl'] = 0;

        $this->assertNull($this->submit([], FetchItGuard::MAX_TTL));
        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], FetchItGuard::MAX_TTL + 1));
    }

    public function testTheSecretSettingSignsTheTokens()
    {
        $token = $this->token();
        $this->modx->options['fetchit.protection.secret'] = 'rotated';

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $token));
    }

    public function testWithoutTheSettingTheKeyComesFromTheSiteId()
    {
        $token = $this->token();

        $this->modx->site_id = 'modxanotherinstallation.1';
        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $token));

        $this->modx->site_id = 'modx0123456789abcdef.12345678';
        $this->assertNull($this->submit([], 10, $token));
    }

    public function testRecognisesTheTokensOfItsForm()
    {
        list($form, $time, $nonce) = $this->parts($this->token());

        $this->assertTrue($this->guard()->isFor(self::ACTION, [FetchItGuard::TOKEN => $this->token()]));
        $this->assertTrue($this->guard()->isFor(self::ACTION, [FetchItGuard::TOKEN => "{$form}.{$time}.{$nonce}." . str_repeat('0', 64)]), 'Even badly signed');
        $this->assertFalse($this->guard()->isFor(self::OTHER, [FetchItGuard::TOKEN => $this->token()]));
        $this->assertFalse($this->guard()->isFor(self::ACTION, ['email' => 'a@b.c']));
    }

    // -------------------------------------------------------------- the time

    public function testTooFastIsRefused()
    {
        $this->assertRefused('too_fast', 'fetchit_err_too_fast', $this->submit([], 2));
    }

    public function testTheNextTokenKeepsTheTimeOfTheFirstRender()
    {
        // A visitor fixing a field right after an error must not be "too fast"
        // over and over.
        $this->assertRefused('too_fast', 'fetchit_err_too_fast', $this->submit([], 2));

        $this->assertNull($this->submit([], 1, $this->guard()->nextToken()));
    }

    public function testMinTimeZeroTurnsTheTimeCheckOff()
    {
        $this->modx->options['fetchit.protection.min_time'] = 0;

        $this->assertNull($this->submit([], 0));
    }

    // -------------------------------------------------------------- the trap

    public function testFilledTrapGetsAFakeSuccessAndIsLogged()
    {
        $this->fetchit->storeActionProperties(self::ACTION, ['snippet' => 'FormIt', 'successMessage' => 'Thanks']);

        $result = $this->submit([$this->guard()->trapName() => 'http://spam.example']);

        $this->assertSame('success', $result['status']);
        $this->assertSame('Thanks', $result['message']);
        $this->assertLogged('the trap field was filled');
        $this->assertArrayNotHasKey($this->guard()->trapName(), $_POST);
    }

    // -------------------------------------------------------- the rate limit

    public function testRateLimitPerFormAndAddress()
    {
        $this->modx->options['fetchit.protection.rate_limit'] = 2;
        $this->modx->options['fetchit.protection.rate_window'] = 600;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        $this->assertNull($this->submit());
        $this->assertNull($this->submit());
        $this->assertRefused('rate', 'fetchit_err_rate', $this->submit());
        $this->assertLogged('rate limit reached');

        $this->assertNull($this->submit([], 10, $this->token(self::OTHER), self::OTHER), 'Another form has its own limit');

        $_SERVER['REMOTE_ADDR'] = '203.0.113.8';
        $this->assertNull($this->submit(), 'Another address has its own limit');

        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $this->now += 600;
        $this->assertNull($this->submit(), 'The window has passed');
    }

    public function testReplayedTokensCountAndStopGettingNewOnes()
    {
        // Replaying a used or expired token must not mint tokens without end.
        $this->modx->options['fetchit.protection.rate_limit'] = 2;
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $token = $this->token();

        $this->assertNull($this->submit([], 10, $token));
        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 0, $token));
        $this->assertNotNull($this->guard()->nextToken(), 'A stale page still gets one to send again');

        $this->assertRefused('rate', 'fetchit_err_rate', $this->submit([], 0, $token));
        $this->assertNull($this->guard()->nextToken(), 'Past the limit, no more tokens');
        $this->assertCount(1, glob($this->modx->getCachePath() . 'fetchit/tokens/*/*'), 'and no more marks');
    }

    public function testPruneDropsOldMarksOfOneShardAtATime()
    {
        $this->modx->options['fetchit.protection.token_ttl'] = 3600;
        $base = $this->modx->getCachePath() . 'fetchit/tokens/';
        foreach (['ab', 'cd'] as $shard) {
            mkdir($base . $shard, 0775, true);
            touch($base . $shard . '/old', time() - 7200);
            touch($base . $shard . '/new');
        }

        $this->guard()->prune('ab');

        $this->assertFileDoesNotExist($base . 'ab/old');
        $this->assertFileExists($base . 'ab/new');
        $this->assertFileExists($base . 'cd/old', 'Other shards wait for their turn');
    }

    public function testTheCounterLivesAsLongAsTheWindow()
    {
        $this->modx->options['fetchit.protection.rate_window'] = 900;

        $this->submit();

        $this->assertContains(900, $this->modx->cacheManager->lifetimes);
    }

    public function testAnUnwritableCounterIsLogged()
    {
        $this->modx->cacheManager->writable = false;

        $this->assertNull($this->submit(), 'Visitors are not refused for it');
        $this->assertLogged('the limit is not enforced');
    }

    public function testBehindATrustedProxyTheClientAddressComesFromTheHeader()
    {
        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20, 10.0.0.9';

        $this->assertSame('10.0.0.5', $this->guard()->clientAddress(), 'No proxy is trusted by default');

        $this->modx->options['fetchit.protection.proxies'] = '10.0.0.0/8';
        $this->assertSame('198.51.100.20', $this->guard()->clientAddress());

        $_SERVER['REMOTE_ADDR'] = '192.0.2.1';
        $this->assertSame('192.0.2.1', $this->guard()->clientAddress(), 'Others cannot forge the header');

        $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
        $this->modx->options['fetchit.protection.ip_header'] = 'CF-Connecting-IP';
        $_SERVER['HTTP_CF_CONNECTING_IP'] = '2001:db8::7';
        $this->assertSame('2001:db8::7', $this->guard()->clientAddress());
    }

    public function testTheRateLimitOfIpv6IsPerNetwork()
    {
        $this->modx->options['fetchit.protection.rate_limit'] = 1;
        $this->modx->options['fetchit.page_cache'] = true;
        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2::7';
        $this->assertNull($this->submit());
        $this->assertNotNull($this->guard()->exchange(self::ACTION, [FetchItGuard::TOKEN => $this->token()]));

        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:2:ffff::8';
        $this->assertRefused('rate', 'fetchit_err_rate', $this->submit());
        $this->assertLogged('address 2001:db8:1:2:ffff::8)');
        $this->assertNull($this->guard()->exchange(self::ACTION, [FetchItGuard::TOKEN => $this->token()]), 'Exchanges too');

        $_SERVER['REMOTE_ADDR'] = '2001:db8:1:3::7';
        $this->assertNull($this->submit(), 'Another /64 has its own limit');
    }

    public function testIpv4WrittenAsIpv6CountsAsIpv4()
    {
        $this->modx->options['fetchit.protection.rate_limit'] = 1;
        $_SERVER['REMOTE_ADDR'] = '::ffff:203.0.113.7';
        $this->assertNull($this->submit());

        $_SERVER['REMOTE_ADDR'] = '::ffff:203.0.113.8';
        $this->assertNull($this->submit(), 'Another address has its own limit');

        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';
        $this->assertRefused('rate', 'fetchit_err_rate', $this->submit());
    }

    /**
     * @dataProvider proxyRanges
     */
    public function testProxyRanges($address, $range, $trusted)
    {
        $_SERVER['REMOTE_ADDR'] = $address;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20';
        $this->modx->options['fetchit.protection.proxies'] = $range;

        $this->assertSame($trusted ? '198.51.100.20' : $address, $this->guard()->clientAddress());
        $this->assertSame([], $this->modx->logged);
    }

    public static function proxyRanges()
    {
        return [
            'mapped address, IPv4 range' => ['::ffff:10.0.0.5', '10.0.0.0/8', true],
            'mapped address, IPv4 proxy' => ['::ffff:10.0.0.5', '10.0.0.5', true],
            'mapped address outside' => ['::ffff:192.0.2.1', '10.0.0.0/8', false],
            'mapped range' => ['10.0.0.5', '::ffff:10.0.0.0/104', true],
            'outside the mapped range' => ['192.0.2.1', '::ffff:10.0.0.0/104', false],
            'mapped proxy' => ['10.0.0.5', '::ffff:10.0.0.5', true],
            'the longest IPv4 mask' => ['10.0.0.5', '10.0.0.5/32', true],
            'mask 0, every hop is a proxy' => ['192.0.2.1', '0.0.0.0/0', false],
            'IPv6 range' => ['2001:db8::5', '2001:db8::/33', true],
            'the longest IPv6 mask' => ['2001:db8::5', '2001:db8::5/128', true],
        ];
    }

    /**
     * @dataProvider brokenRanges
     */
    public function testAProxyRangeWithABrokenMaskIsSkippedAndLoggedOnce($range, $address)
    {
        $_SERVER['REMOTE_ADDR'] = $address;
        $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.20';
        $this->modx->options['fetchit.protection.proxies'] = $range;

        $this->assertSame($address, $this->guard()->clientAddress());
        $this->guard()->clientAddress();
        $this->assertCount(1, $this->modx->logged, 'Once per request');
        $this->assertLogged('"' . $range . '"');

        $this->modx->options['fetchit.protection.proxies'] = $range . ', ' . $address;
        $this->assertSame('198.51.100.20', $this->guard()->clientAddress(), 'The other entries still work');
    }

    public static function brokenRanges()
    {
        return [
            'empty' => ['10.0.0.0/', '192.0.2.1'],
            'not a number' => ['10.0.0.0/x', '192.0.2.1'],
            'a number and a letter' => ['192.0.2.0/24x', '192.0.2.1'],
            'negative' => ['10.0.0.0/-1', '192.0.2.1'],
            'too long for IPv4' => ['192.0.2.1/33', '192.0.2.1'],
            'too long for IPv6' => ['2001:db8::1/129', '2001:db8::1'],
        ];
    }

    // ---------------------------------------------------------- the tallies

    public function stores()
    {
        return [['files'], ['db']];
    }

    /**
     * @dataProvider stores
     */
    public function testEveryOutcomeIsTalliedByDay($store)
    {
        if ($store === 'db') {
            $this->modx->pdo = fetchit_test_modx()->pdo;
            $this->modx->options['table_prefix'] = 'fetchit_test_';
            (new FetchItDbStore($this->modx, function () {}))->install();
        }
        $this->modx->options['fetchit.protection.store'] = $store;
        $this->modx->options['fetchit.protection.rate_limit'] = 0;
        // mark() prunes at random against the real clock, so the days are relative
        // to it, and the rate counter of noon outlives the day.
        $this->modx->options['fetchit.protection.rate_window'] = 86400;
        $this->now = strtotime('yesterday 12:00');

        $this->submit();
        $this->now = strtotime('today 12:00');
        $this->submit();
        $this->submit();
        $this->submit([], 10, 'not a token');
        $this->submit([], 1);
        $this->submit([$this->guard()->trapName() => 'spam']);
        $this->modx->options['fetchit.protection.pow'] = 20;
        $this->submit();
        $this->modx->options['fetchit.protection.pow'] = 0;
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function (array $params, modX $modx) {
            $modx->event->output('No');
        };
        $this->submit();
        $this->modx->options['fetchit.protection.rate_limit'] = 1;
        $this->submit();
        $this->submit();

        $tallies = $this->guard()->tallies();
        $days = array_map(function ($ago) {
            return date('Y-m-d', strtotime("today -{$ago} days"));
        }, range(0, 6));
        $this->assertSame($days, array_keys($tallies));
        $this->assertEquals(['accepted' => 2, 'token' => 1, 'too_fast' => 1, 'trap' => 1, 'pow' => 1, 'plugin' => 2, 'rate' => 1], $tallies[$days[0]]);
        $this->assertSame(['accepted' => 1], $tallies[$days[1]]);
        $this->assertSame([], $tallies[$days[2]]);
    }

    public function testExchangesAndAProtectionTurnedOffAreNotTallied()
    {
        $this->modx->options['fetchit.page_cache'] = true;
        $this->guard()->exchange(self::ACTION, [FetchItGuard::TOKEN => $this->token()]);
        $this->guard()->exchange(self::ACTION, []);
        $this->modx->options['fetchit.protection'] = false;
        $this->submit();

        $this->assertSame([], array_filter($this->guard()->tallies()));
    }

    public function testTalliesThatCannotBeWrittenDoNotRefuse()
    {
        mkdir($this->modx->getCachePath() . 'fetchit');
        touch($this->modx->getCachePath() . 'fetchit/tallies');

        $this->assertNull($this->submit());
        $this->assertLogged('the counters of the dashboard widget miss submissions');
        $this->assertNull($this->guard()->tallies(), 'Not zeros');
    }

    /**
     * What the dashboard widget shows, in English. It takes the shared
     * instance, with the real clock.
     *
     * @param array $tallies Days ago => [outcome => number]
     */
    private function widget(array $tallies = [])
    {
        $modx = $this->modx;
        $_lang = [];
        include MODX_CORE_PATH . 'components/fetchit/lexicon/en/default.inc.php';
        $modx->lexicon->entries = $_lang;
        $modx->options['manager_url'] = '/manager/';
        $store = FetchIt::service($modx)->guard()->store();
        foreach ($tallies as $ago => $counts) {
            foreach ($counts as $outcome => $count) {
                for ($n = 0; $n < $count; $n++) {
                    $store->tally(date('Y-m-d', strtotime("-{$ago} days")), $outcome, time());
                }
            }
        }

        return include MODX_CORE_PATH . 'components/fetchit/elements/widgets/fetchit.php';
    }

    public function testTheWidgetShowsTheTallies()
    {
        $outcomes = ['accepted', 'token', 'rate', 'trap', 'pow', 'too_fast', 'captcha', 'captcha_unavailable', 'plugin'];
        // Without a session everything is allowed, the settings too.
        $this->modx->sessionState = modX::SESSION_STATE_UNINITIALIZED;
        $html = $this->widget([array_combine($outcomes, range(1, 9)), array_fill_keys($outcomes, 1)]);

        $this->assertStringContainsString('aria-label="Submissions: 54. Let through: 2 (4%). Refused: 52 (96%)."', $html);
        foreach (array_slice($outcomes, 1) as $i => $outcome) {
            $this->assertStringContainsString('<circle cx="78" cy="78" r="67" data-key="' . $outcome . '"', $html);
            $this->assertMatchesRegularExpression('~<li data-key="' . $outcome . '".*?<b>' . ($i + 3) . '</b> '
                . '<span class="fetchit-widget__share">' . round(($i + 3) / 52 * 100) . '%</span></li>~', $html);
        }
        $this->assertStringContainsString('>' . date('M j', strtotime('-1 day')) . ': 1 let through, 8 refused<', $html);
        $this->assertStringContainsString('>' . date('M j') . ': 1 let through, 44 refused<', $html);
        $this->assertStringContainsString('>' . date('M j', strtotime('-6 days')) . ': 0 let through, 0 refused<', $html);
        $this->assertStringContainsString('href="/manager/?a=system/settings&amp;ns=fetchit"', $html);
        $this->assertStringNotContainsString('fetchit_widget', $html, 'Every key is in the lexicon');
    }

    public function testTheWidgetLeavesOutReasonsWithNoRefusals()
    {
        $html = $this->widget([['accepted' => 299, 'trap' => 1]]);

        $this->assertSame(1, substr_count($html, '<li data-key='));
        $this->assertSame(2, substr_count($html, '<circle'));
        $this->assertStringContainsString('Refused: 1 (&lt;1%)', $html, 'Not 0%');
        $this->assertStringContainsString('Let through: 299 (&gt;99%)', $html, 'Not 100%');
    }

    public function testTheWidgetTellsThatNothingWasRefused()
    {
        $html = $this->widget([['accepted' => 2]]);

        $this->assertStringContainsString('The protection refused no submissions', $html);
        $this->assertStringNotContainsString('<li data-key=', $html);
    }

    public function testTheWidgetWithoutSubmissionsOrProtection()
    {
        $html = $this->widget();
        $this->assertStringContainsString('No submissions over the last 7 days', $html);
        $this->assertStringNotContainsString('data-key', $html);

        $this->modx->options['fetchit.protection'] = false;
        $html = $this->widget();
        $this->assertStringContainsString('The protection is off', $html);
        $this->assertStringNotContainsString('No submissions', $html);

        $html = $this->widget([['accepted' => 1]]);
        $this->assertStringContainsString('The protection is off', $html);
        $this->assertStringContainsString('Submissions: 1.', $html, 'What was counted before stays');
    }

    public function testTheWidgetHidesTheSettingsFromThoseWhoCannotOpenThem()
    {
        $this->assertStringNotContainsString('system/settings', $this->widget());
    }

    public function testTheWidgetTellsThatTheCountersCannotBeRead()
    {
        $this->modx->options['fetchit.protection.store'] = 'typo';

        $this->assertStringContainsString('<p>The counters cannot be read, see the error log.</p>', $this->widget());
    }

    // ---------------------------------------------------------- the plugins

    public function testAPluginCanRefuseASubmission()
    {
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function (array $params, modX $modx) {
            if (strpos($params['fields']['email'], 'spam') !== false) {
                $modx->event->output('Blocked address');
            }
        };

        $this->assertNull($this->submit(['email' => 'ann@example.com']));
        $this->assertRefused('plugin', 'Blocked address', $this->submit(['email' => 'spam@example.com']));

        list($event, $params) = end($this->modx->invoked);
        $this->assertSame('OnFetchItBeforeProcess', $event);
        $this->assertSame(self::ACTION, $params['action']);
        $this->assertSame($this->fetchit, $params['FetchIt']);
        $this->assertArrayNotHasKey(FetchItGuard::TOKEN, $params['fields']);
    }

    public function testReturningTextFromAPluginDoesNotRefuse()
    {
        // As in MODX: only $modx->event->output() counts.
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function () {
            return 'Spam';
        };

        $this->assertNull($this->submit(['email' => 'a@b.c']));
    }

    public function testNonTextPluginOutputIsLoggedNotObeyed()
    {
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function (array $params, modX $modx) {
            $modx->event->output(['email' => 'Blocked']);
        };

        $this->assertNull($this->submit(['email' => 'a@b.c']));
        $this->assertLogged('only a string refuses the submission');
    }

    public function testThePluginEventRunsWithProtectionOff()
    {
        $this->modx->options['fetchit.protection'] = false;
        $fetchit = $this->fetchit();
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function (array $params, modX $modx) {
            $modx->event->output('No');
        };
        $post = ['email' => 'a@b.c'];

        $this->assertSame('No', $fetchit->guard()->check(self::ACTION, $post)['message']);
    }

    public function testProtectionOffLetsSubmissionsWithoutATokenThrough()
    {
        $this->modx->options['fetchit.protection'] = false;
        $post = ['email' => 'a@b.c'];

        $this->assertNull($this->fetchit()->guard()->check(self::ACTION, $post));
    }

    // ------------------------------------------------------------ the log

    public function testLogLevels()
    {
        $this->modx->options['fetchit.protection.log'] = 0;
        $this->submit([$this->guard()->trapName() => 'x']);
        $this->assertSame([], $this->modx->logged, 'Level 0 logs nothing');

        $this->modx->options['fetchit.protection.log'] = 1;
        $this->submit([], 1);
        $this->assertSame([], $this->modx->logged, 'Level 1 leaves out plain refusals');

        $this->modx->options['fetchit.protection.log'] = 2;
        $this->submit([], 1);
        $this->assertLogged('after the page was rendered');
    }

    // ------------------------------------------------ a plain POST to the page

    private function handler()
    {
        $snippet = new FakeSnippet('Handler', function () {
            return '';
        });
        $this->modx->snippets['Handler'] = $snippet;
        $this->fetchit->storeActionProperties(self::ACTION, ['snippet' => 'Handler']);

        return $snippet;
    }

    public function testPagePostWithAValidTokenIsProcessed()
    {
        $snippet = $this->handler();
        $_POST = [FetchItGuard::TOKEN => $this->token(), $this->guard()->trapName() => '', 'email' => 'a@b.c'];
        $this->now += 10;

        $this->fetchit->processPage(self::ACTION, []);

        $this->assertSame(['email' => 'a@b.c'], $snippet->received['fields']);
        $this->assertSame(['email' => 'a@b.c'], $_POST);
    }

    public function testPagePostPassesTheFilesLikeASubmissionOfTheScript()
    {
        $snippet = $this->handler();
        $file = ['name' => 'cv.pdf', 'type' => '', 'tmp_name' => '/tmp/x', 'error' => 0, 'size' => 1];
        $_FILES = ['attachment' => $file];
        $_POST = [FetchItGuard::TOKEN => $this->token(), 'email' => 'a@b.c'];
        $this->now += 10;

        $this->fetchit->processPage(self::ACTION, []);

        $this->assertSame(['attachment' => $file, 'email' => 'a@b.c'], $snippet->received['fields']);
    }

    public function testPagePostOfAnotherFormOnlyRunsThePreHooks()
    {
        // FormIt runs its preHooks on every page view; a POST without a
        // token of this form must not look like a submission to it.
        $snippet = $this->handler();
        $_POST = ['email' => 'bot@example.com'];

        $this->fetchit->processPage(self::ACTION, []);

        $this->assertSame([], $snippet->received['fields']);
        $this->assertSame([], $snippet->seenPost);
        $this->assertSame(['email' => 'bot@example.com'], $_POST, 'The POST is back for the rest of the page');
    }

    public function testPagePostThatIsRefusedKeepsTheValuesEscaped()
    {
        $snippet = $this->handler();
        $snippet->onProcess = function () {
            // A FormIt preHook that fills in placeholders runs first.
            $this->modx->setPlaceholder('form.name', 'prefilled');
        };
        $_POST = [FetchItGuard::TOKEN => $this->token(), 'name' => '<b>Ann</b>'];
        $this->now += 1;

        $this->fetchit->processPage(self::ACTION, ['placeholderPrefix' => 'form.']);

        $this->assertSame(1, $this->modx->placeholders['form.validation_error']);
        $this->assertSame('fetchit_err_too_fast', $this->modx->placeholders['form.validation_error_message']);
        $this->assertSame('&lt;b&gt;Ann&lt;/b&gt;', $this->modx->placeholders['form.name']);
        $this->assertSame([], $snippet->seenPost, 'FormIt only ran its preHooks');
    }

    public function testPagePostWithABadlySignedTokenOfTheFormIsShownAsExpired()
    {
        // After a change of the key the visitor sees why, and keeps the values.
        $this->handler();
        list($form, $time, $nonce) = $this->parts($this->token());
        $_POST = [FetchItGuard::TOKEN => "{$form}.{$time}.{$nonce}." . str_repeat('0', 64), 'name' => 'Ann'];

        $this->fetchit->processPage(self::ACTION, []);

        $this->assertSame('fetchit_err_token', $this->modx->placeholders['fi.validation_error_message']);
        $this->assertSame('Ann', $this->modx->placeholders['fi.name']);
    }

    public function testPagePostCaughtInTheTrapLooksSent()
    {
        $this->handler();
        $_POST = [FetchItGuard::TOKEN => $this->token(), $this->guard()->trapName() => 'x'];
        $this->now += 10;

        $this->fetchit->processPage(self::ACTION, []);

        $this->assertSame(1, $this->modx->placeholders['fi.success']);
        $this->assertSame('fetchit_success_submit', $this->modx->placeholders['fi.successMessage']);
    }

    public function testTheSameFormIsHandledOncePerRequest()
    {
        // Two identical snippet calls share the action: the second must not
        // report the token the first one used as expired.
        $snippet = $this->handler();
        $_POST = [FetchItGuard::TOKEN => $this->token(), 'email' => 'a@b.c'];
        $this->now += 10;

        $this->fetchit->processPage(self::ACTION, []);
        $_POST[FetchItGuard::TOKEN] = 'still there for the second call';
        $this->fetchit()->processPage(self::ACTION, []);

        $this->assertArrayNotHasKey('fi.validation_error', $this->modx->placeholders);
        $this->assertSame([], $snippet->received['fields'], 'The second call only ran the preHooks');
    }

    // ------------------------------------------------------- the responses

    public function testAPassedSubmissionGetsTheNextToken()
    {
        $this->assertNull($this->submit());

        $this->assertNull($this->submit([], 0, $this->guard()->nextToken()), 'The page can send again at once');
    }

    public function testFetchItTurnsTheResultIntoAResponse()
    {
        $_POST = $post = ['email' => 'a@b.c'];

        $response = json_decode($this->fetchit->protect(self::ACTION, $post), true);

        $this->assertFalse($response['success']);
        $this->assertSame('fetchit_err_token', $response['message']);
    }


    // ------------------------------------------------------------- the store

    public function testTheRateCounterKeyHidesTheAddress()
    {
        // md5 of an IPv4 address is reversed in minutes.
        $_SERVER['REMOTE_ADDR'] = '203.0.113.7';

        $this->submit();

        $keys = array_values(preg_grep('#^fetchit/rate/#', array_keys($this->modx->cacheManager->items)));
        $this->assertCount(1, $keys);
        $this->assertMatchesRegularExpression('#^fetchit/rate/[0-9a-f]{64}$#', $keys[0]);
        $this->assertNotSame('fetchit/rate/' . md5(self::ACTION . '|203.0.113.7'), $keys[0]);
    }

    public function testTheStoreSettingIgnoresCaseAndSpaces()
    {
        $this->modx->options['fetchit.protection.store'] = ' Files ';

        $this->assertNull($this->submit());
    }

    public function testAnUnknownStoreRefusesAndIsLogged()
    {
        // A typo must not quietly fall back to the files of one server.
        $this->modx->options['fetchit.protection.store'] = 'redis';

        $this->assertRefused('store', 'fetchit_err_store', $this->submit());
        $this->assertLogged('fetchit.protection.store is "redis"');
        $this->assertNull($this->guard()->store());
    }

    /**
     * fetchit.protection.store db on the database of FETCHIT_TEST_DSN, or
     * SQLite in memory; tearDown() drops the table.
     *
     * @param bool $install Whether the table is there
     */
    private function databaseStore($install = true)
    {
        // mark() prunes at random against the real clock: the fake one goes
        // to the future so that no mark is already expired for it.
        $this->now = time() + 86400;
        $this->modx->options['fetchit.protection.store'] = 'db';
        $this->modx->options['table_prefix'] = 'fetchit_test_';
        $this->modx->pdo = fetchit_test_modx()->pdo;
        $table = new FetchItDbStore($this->modx, function () {});
        $table->uninstall();
        if ($install) {
            $this->assertTrue($table->install());
        }
    }

    public function testADatabaseStoreWithoutItsTableRefuses()
    {
        $this->databaseStore(false);

        $this->assertRefused('store', 'fetchit_err_store', $this->submit());
        $this->assertLogged('[FetchIt] The table fetchit_test_fetchit_store failed on ');
    }

    public function testProblemsOfTheDatabaseStoreAreLoggedWhateverTheLogLevel()
    {
        // fetchit.protection.log is about refusals; a broken table refuses everyone.
        $this->databaseStore(false);
        $this->modx->options['fetchit.protection.log'] = 0;
        $this->modx->options['fetchit.protection.rate_limit'] = 10;

        $this->assertRefused('store', 'fetchit_err_store', $this->submit());
        $this->assertLogged('[FetchIt] The table fetchit_test_fetchit_store failed on hit');
    }

    public function testADatabaseStoreRefusesWhenOnlyTheCounterFails()
    {
        // Strict: the table was chosen for a limit that holds.
        $this->databaseStore(false);
        $this->modx->options['fetchit.protection.rate_limit'] = 10;

        $result = $this->submit();

        $this->assertRefused('store', 'fetchit_err_store', $result);
        $this->assertNotLogged('rate limit reached');
    }

    public function testTheDatabaseStoreWorks()
    {
        $this->databaseStore();
        $token = $this->token();

        $this->assertNull($this->submit([], 10, $token));
        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $token));
    }

    public function testADatabaseMarkOutlivesTheTokenByAMinute()
    {
        // As the marks in files: servers with clocks a little apart.
        $this->databaseStore();
        $this->modx->options['fetchit.protection.token_ttl'] = 3600;

        $this->assertNull($this->submit());

        $expires = $this->modx->pdo->query("SELECT expires FROM fetchit_test_fetchit_store WHERE k LIKE 'm:%'")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame([$this->now + 3600 + 60], array_map('intval', $expires));
    }

    // ----------------------------------------------------- the fresh token

    private function pageCache()
    {
        $this->modx->options['fetchit.page_cache'] = true;
    }

    private function exchange($token, $action = self::ACTION)
    {
        return $this->guard()->exchange($action, [FetchItGuard::TOKEN => $token]);
    }

    public function testNoExchangeWithoutThePageCache()
    {
        $this->assertNull($this->exchange($this->token()));
        $this->assertNull($this->guard()->reason());
    }

    public function testNoExchangeWithProtectionOff()
    {
        $this->pageCache();
        $this->modx->options['fetchit.protection'] = false;

        $this->assertNull($this->exchange($this->token()));
        $this->assertNull($this->guard()->reason());
    }

    public function testAnExchangeGivesATokenOfNow()
    {
        $this->pageCache();
        $old = $this->token();
        $this->now += 5000;

        $fresh = $this->exchange($old);

        $this->assertSame((string)$this->now, $this->parts($fresh)[1]);
        $this->assertNotSame($this->parts($old)[2], $this->parts($fresh)[2]);
        $this->assertRefused('too_fast', 'fetchit_err_too_fast', $this->submit([], 1, $fresh));
    }

    public function testTheFreshTokenPassesAfterTheFillTime()
    {
        $this->pageCache();

        $this->assertNull($this->submit([], 3, $this->exchange($this->token())));
    }

    public function testAnExchangeTakesUsedAndExpiredTokens()
    {
        // The token of a cached page was used by someone else, long ago.
        $this->pageCache();
        $token = $this->token();
        $this->assertNull($this->submit([], 10, $token));
        $this->now += 40 * 86400;

        $this->assertNotNull($this->exchange($token));
    }

    public function testAnExchangeDoesNotMarkTheToken()
    {
        $this->pageCache();
        $token = $this->token();
        $this->exchange($token);

        $this->assertNull($this->submit([], 10, $token));
    }

    public function testAnExchangeNeedsAWellSignedTokenOfTheForm()
    {
        $this->pageCache();
        $parts = $this->parts($this->token());
        $parts[3] = str_repeat('0', 64);

        foreach (['', 'garbage', $this->token(self::OTHER), implode('.', $parts)] as $token) {
            $this->assertNull($this->exchange($token), $token);
            $this->assertSame('token', $this->guard()->reason());
        }
    }

    public function testExchangesHaveALimitOfTheirOwn()
    {
        $this->pageCache();
        $this->modx->options['fetchit.protection.rate_limit'] = 2;
        $token = $this->token();

        $this->assertNotNull($this->exchange($token));
        $this->assertNotNull($this->exchange($token));
        $this->assertNull($this->exchange($token));
        $this->assertSame('rate', $this->guard()->reason());

        $this->assertNull($this->submit(), 'Submissions keep their own limit');
    }

    public function testAnExchangeRefusedForTheRateLeavesThePageTokenUsable()
    {
        $this->pageCache();
        $this->modx->options['fetchit.protection.rate_limit'] = 1;
        $token = $this->token();

        $this->assertNotNull($this->exchange($token));
        $this->assertNull($this->exchange($token));
        $this->assertSame('rate', $this->guard()->reason());

        $this->assertNull($this->submit([], 3, $token), 'Neither marked nor counted for submissions');
    }

    public function testAnExchangeWithAFailingStrictStoreRefuses()
    {
        $this->pageCache();
        $this->databaseStore(false);

        $this->assertNull($this->exchange($this->token()));
        $this->assertSame('store', $this->guard()->reason());
    }

    public function testWithThePageCacheAUsedTokenGetsATokenOfNow()
    {
        // A bot replaying the token of a cached page waits min_time each time.
        $this->pageCache();
        $token = $this->token();
        $this->assertNull($this->submit([], 10, $token));

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 10, $token));
        $next = $this->guard()->nextToken();

        $this->assertSame((string)$this->now, $this->parts($next)[1]);
        $this->assertRefused('too_fast', 'fetchit_err_too_fast', $this->submit([], 1, $next));
    }

    public function testWithThePageCacheAnExpiredTokenGetsATokenOfNow()
    {
        $this->pageCache();
        $this->modx->options['fetchit.protection.token_ttl'] = 3600;

        $this->assertRefused('token', 'fetchit_err_token', $this->submit([], 3601));

        $this->assertSame((string)$this->now, $this->parts($this->guard()->nextToken())[1]);
    }

    public function testWithThePageCacheARetryKeepsTheTimeOfTheFirstRender()
    {
        $this->pageCache();
        $token = $this->token();

        $this->assertRefused('too_fast', 'fetchit_err_too_fast', $this->submit([], 1, $token));

        $this->assertSame($this->parts($token)[1], $this->parts($this->guard()->nextToken())[1]);
    }

    /**
     * The time of the next token without fetchit.page_cache, as FetchIt 4.0
     * gives it, for every outcome of a check.
     */
    public function testWithoutThePageCacheTheNextTokenIsAsBefore()
    {
        $render = $this->now;
        $minTime = 3;
        $cases = [
            'passed' => function () { return $this->submit([], 10); },
            'too fast' => function () { return $this->submit([], 1); },
            'trap' => function () { return $this->submit([$this->guard()->trapName() => 'x'], 10); },
        ];
        foreach ($cases as $case => $send) {
            $this->now = $render;
            $send();
            $this->assertSame((string)$render, $this->parts($this->guard()->nextToken())[1], $case);
        }

        $this->now = $render;
        $token = $this->token();
        $this->submit([], 10, $token);
        $this->submit([], 10, $token);
        $this->assertSame((string)$render, $this->parts($this->guard()->nextToken())[1], 'used');

        $this->modx->options['fetchit.protection.token_ttl'] = 3600;
        $this->now = $render;
        $this->submit([], 3601);
        $this->assertSame((string)($this->now - $minTime), $this->parts($this->guard()->nextToken())[1], 'expired');
    }

    // ------------------------------------------------------- submission keys

    const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';

    public function testASubmissionKeyBelongsToTheFormAndTheSite()
    {
        $key = $this->guard()->submissionKey(self::ACTION, self::UUID);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $key);
        $this->assertSame($key, $this->guard()->submissionKey(self::ACTION, strtoupper(self::UUID)));
        $this->assertNotSame($key, $this->guard()->submissionKey(self::OTHER, self::UUID));
        $this->modx->options['fetchit.protection.secret'] = 'another site';
        $this->assertNotSame($key, $this->fetchit()->guard()->submissionKey(self::ACTION, self::UUID));
    }

    public function testOnlyAUuidIsASubmissionKey()
    {
        foreach (['', 'abc', self::UUID . 'x', ' ' . self::UUID, '0f8fad5bd9cb469fa16570867728950e', ['x']] as $value) {
            $this->assertNull($this->guard()->submissionKey(self::ACTION, $value));
        }
    }

    public function testRenewGivesANewTokenForAWellSignedOneEvenUsed()
    {
        $token = $this->token();
        $this->submit([], 10, $token);

        $next = $this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]);

        $this->assertMatchesRegularExpression('/^01234567\.\d+\.[0-9a-f]{16}\.[0-9a-f]{64}$/', $next);
        $this->assertNotSame($token, $next);
        $forged = substr($token, 0, -1) . (substr($token, -1) === '0' ? '1' : '0');
        $this->assertNull($this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $forged]));
        $this->assertNull($this->guard()->renew(self::OTHER, [FetchItGuard::TOKEN => $token]));
        $this->assertNull($this->guard()->renew(self::ACTION, []));
    }

    public function testRenewKeepsTheTimeOfTheTokenSent()
    {
        $token = $this->token();
        $this->now += 10;

        $next = $this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]);

        $this->assertSame($this->parts($token)[1], $this->parts($next)[1]);
    }

    public function testRenewTimesThePageCacheTokenNow()
    {
        $this->pageCache();
        $token = $this->token();
        $this->now += 100;

        $next = $this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]);

        $this->assertSame((string)$this->now, $this->parts($next)[1]);
    }

    public function testRenewTimesAnExpiredTokenNowLessMinTime()
    {
        $this->modx->options['fetchit.protection.token_ttl'] = 3600;
        $token = $this->token();
        $this->now += 3601;

        $next = $this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]);

        $this->assertSame((string)($this->now - 3), $this->parts($next)[1]);
    }

    public function testRenewGivesNothingWithoutTheProtection()
    {
        $token = $this->token();
        $this->modx->options['fetchit.protection'] = false;

        $this->assertNull($this->fetchit()->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]));
    }

    public function testRenewCountsAgainstTheLimitOfExchanges()
    {
        $this->modx->options['fetchit.protection.rate_limit'] = 1;
        $this->modx->options['fetchit.protection.rate_window'] = 600;
        $token = $this->token();

        $this->assertNotNull($this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]));
        $this->assertNull($this->guard()->renew(self::ACTION, [FetchItGuard::TOKEN => $token]));
        $this->assertNotNull($this->guard()->renew(self::OTHER, [FetchItGuard::TOKEN => $this->token(self::OTHER)]), 'Each form has its own counter');
    }

    public function testARetryPastTheLimitGetsTheKeptAnswerWithoutAToken()
    {
        $this->modx->options['fetchit.protection.rate_limit'] = 1;
        $this->modx->options['fetchit.protection.rate_window'] = 600;
        $this->modx->snippets['Handler'] = new FakeSnippet('Handler', function () {
            return '{"success":true,"message":"Sent","data":[]}';
        });
        $this->fetchit->storeActionProperties(self::ACTION, ['snippet' => 'Handler']);
        $token = $this->token();
        $this->now += 10;
        $post = [FetchItGuard::TOKEN => $token, $this->guard()->trapName() => ''];
        $headers = [];
        $header = function ($line) use (&$headers) {
            $headers[] = $line;
        };
        $first = $this->fetchit->submit(self::ACTION, $post, self::UUID, $header);
        $this->fetchit()->submit(self::ACTION, $post, self::UUID, $header);
        $headers = [];

        $retry = $this->fetchit()->submit(self::ACTION, $post, self::UUID, $header);

        $this->assertTrue(json_decode($first['body'], true)['success']);
        $this->assertSame($first, $retry);
        $this->assertSame([], $headers);
    }

    public function testAnAnswerIsKeptByTheKeyOnTheClockOfTheGuard()
    {
        $key = $this->guard()->submissionKey(self::ACTION, self::UUID);

        $this->assertNull($this->guard()->loadAnswer($key));
        $this->assertSame('marked', $this->guard()->claim($key));
        $this->assertSame('used', $this->guard()->claim($key));
        $this->assertSame('', $this->guard()->loadAnswer($key));
        $this->assertTrue($this->guard()->saveAnswer($key, '{"success":true}'));
        $this->assertSame('{"success":true}', $this->guard()->loadAnswer($key));
        $this->now += FetchItStore::ANSWER_TTL + 1;
        $this->assertNull($this->guard()->loadAnswer($key));
    }

    public function testAnswersFailWithAStoreSettingThatIsNotKnown()
    {
        $this->modx->options['fetchit.protection.store'] = 'redis';
        $guard = $this->fetchit()->guard();
        $key = $guard->submissionKey(self::ACTION, self::UUID);

        $this->assertSame('failed', $guard->claim($key));
        $this->assertFalse($guard->loadAnswer($key));
        $this->assertFalse($guard->saveAnswer($key, '{}'));
    }

    public function testARetryOfAProcessedSubmissionGetsTheAnswerAndANewToken()
    {
        $runs = 0;
        $this->modx->snippets['Handler'] = new FakeSnippet('Handler', function () use (&$runs) {
            $runs++;

            return '{"success":true,"message":"Sent","data":[]}';
        });
        $this->fetchit->storeActionProperties(self::ACTION, ['snippet' => 'Handler']);
        $token = $this->token();
        $this->now += 10;
        $post = [FetchItGuard::TOKEN => $token, $this->guard()->trapName() => '', 'email' => 'a@b.c'];
        $headers = [];
        $header = function ($line) use (&$headers) {
            $headers[] = $line;
        };

        $first = $this->fetchit->submit(self::ACTION, $post, self::UUID, $header);
        $headers = [];
        $retry = $this->fetchit()->submit(self::ACTION, $post, self::UUID, $header);

        $this->assertSame(1, $runs);
        $this->assertSame($first['body'], $retry['body']);
        $this->assertCount(1, $headers);
        $this->assertStringStartsWith('X-FetchIt-Token: 01234567.', $headers[0]);
    }

    public function testATokenRefusedIsAnsweredAsBefore()
    {
        $this->fetchit->storeActionProperties(self::ACTION, ['snippet' => 'Handler']);
        $token = $this->token();
        $this->now += 10;
        $post = [FetchItGuard::TOKEN => $token, $this->guard()->trapName() => ''];
        $headers = [];
        $header = function ($line) use (&$headers) {
            $headers[] = $line;
        };
        $this->modx->snippets['Handler'] = new FakeSnippet('Handler', function () {
            return '{"success":true,"message":"Sent","data":[]}';
        });
        $this->fetchit->submit(self::ACTION, $post, '', $header);
        $headers = [];

        $answer = $this->fetchit()->submit(self::ACTION, $post, '', $header);

        $this->assertSame(200, $answer['status']);
        $this->assertFalse(json_decode($answer['body'], true)['success']);
        $this->assertContains('X-FetchIt-Refused: token', $headers);
        $this->assertStringStartsWith('X-FetchIt-Token: ', $headers[0]);
    }

    // ---------------------------------------- submission keys and the protection

    /** @var string[] */
    private $headers = [];

    /**
     * A processing snippet that counts its runs, for the form $action.
     */
    private function counted($name = 'Handler', $action = self::ACTION)
    {
        $runs = 0;
        $snippet = $this->modx->snippets[$name] = new FakeSnippet($name, function () use (&$runs, $name) {
            $runs++;

            return json_encode(['success' => true, 'message' => "{$name} run {$runs}", 'data' => []]);
        });
        $snippet->runs = &$runs;
        $this->fetchit->storeActionProperties($action, ['snippet' => $name]);

        return $snippet;
    }

    private function send(FetchIt $fetchit, array $post, $action = self::ACTION, $submission = self::UUID)
    {
        $this->headers = [];

        return $fetchit->submit($action, $post, $submission, function ($line) {
            $this->headers[] = $line;
        });
    }

    /**
     * The POST of a form with $token, sent 10 seconds after it was rendered.
     */
    private function filled($token)
    {
        $this->now += 10;

        return [FetchItGuard::TOKEN => $token, $this->guard()->trapName() => '', 'email' => 'a@b.c'];
    }

    /**
     * A FetchIt whose guard is $guard, on the clock of the test.
     */
    private function guardedBy(FetchItGuard $guard)
    {
        $guard->setClock(function () {
            return $this->now;
        });
        $fetchit = new GuardedFetchIt($this->modx);
        $fetchit->useGuard($guard);

        return $fetchit;
    }

    public function testASubmissionKeyWithoutATokenIsRefused()
    {
        $snippet = $this->counted();
        $post = $this->filled($this->token());
        unset($post[FetchItGuard::TOKEN]);

        $answer = $this->send($this->fetchit, $post);

        $this->assertFalse(json_decode($answer['body'], true)['success']);
        $this->assertSame(0, $snippet->runs);
        $this->assertNull($this->guard()->loadAnswer($this->guard()->submissionKey(self::ACTION, self::UUID)));
    }

    public function testASubmissionKeyWithAForgedTokenIsRefused()
    {
        $snippet = $this->counted();
        $token = $this->token();
        $post = $this->filled(substr($token, 0, -1) . (substr($token, -1) === '0' ? '1' : '0'));

        $answer = $this->send($this->fetchit, $post);

        $this->assertFalse(json_decode($answer['body'], true)['success']);
        $this->assertSame('token', $this->guard()->reason());
        $this->assertSame(0, $snippet->runs);
        $this->assertNull($this->guard()->loadAnswer($this->guard()->submissionKey(self::ACTION, self::UUID)));
    }

    public function testARetryWithAGarbageTokenGetsTheKeptAnswerAndNoToken()
    {
        $snippet = $this->counted();
        $post = $this->filled($this->token());
        $first = $this->send($this->fetchit, $post);
        $post[FetchItGuard::TOKEN] = 'garbage';

        $retry = $this->send($this->fetchit(), $post);

        $this->assertSame(1, $snippet->runs);
        $this->assertSame($first['body'], $retry['body']);
        $this->assertSame([], $this->headers);
    }

    public function testTheSameUuidForAnotherFormProcessesThatForm()
    {
        $handler = $this->counted();
        $other = $this->counted('Other', self::OTHER);
        $this->send($this->fetchit, $this->filled($this->token()));

        $answer = $this->send($this->fetchit(), $this->filled($this->token(self::OTHER)), self::OTHER);

        $this->assertSame('Other run 1', json_decode($answer['body'], true)['message']);
        $this->assertSame(1, $handler->runs);
        $this->assertSame(1, $other->runs);
    }

    public function testASubmissionTakenMeanwhileIsPendingAndStillGetsTheNextToken()
    {
        // The first attempt took the key between loadAnswer() and claim() of this one.
        $snippet = $this->counted();
        $guard = new ScriptedGuard($this->fetchit);
        $guard->loads = false;
        $guard->claimed = FetchItStore::USED;

        $answer = $this->send($this->guardedBy($guard), $this->filled($this->token()));

        $this->assertSame(409, $answer['status']);
        $this->assertSame(0, $snippet->runs);
        $this->assertCount(2, $this->headers);
        $this->assertStringStartsWith('X-FetchIt-Token: 01234567.', $this->headers[0]);
        $this->assertSame('X-FetchIt-Refused: pending', $this->headers[1]);
    }

    public function testAKeyThatCannotBeTakenStillProcessesTheFormOnce()
    {
        // A file where the directory of the answers should be.
        mkdir($this->modx->getCachePath() . 'fetchit', 0775, true);
        touch($this->modx->getCachePath() . 'fetchit/answers');
        $snippet = $this->counted();

        $answer = $this->send($this->fetchit, $this->filled($this->token()));

        $this->assertSame(1, $snippet->runs);
        $this->assertSame('Handler run 1', json_decode($answer['body'], true)['message']);
        $this->assertNull($this->guard()->loadAnswer($this->guard()->submissionKey(self::ACTION, self::UUID)));
        $this->assertLogged('may process it twice');
        $this->assertNotLogged('still processed');
    }

    public function testAnAnswerThatCannotBeKeptLeavesTheRetryPending()
    {
        $snippet = $this->counted();
        $guard = new ScriptedGuard($this->fetchit);
        $guard->saves = false;
        $post = $this->filled($this->token());
        $this->send($this->guardedBy($guard), $post);

        $retry = $this->send($this->fetchit(), $post);

        $this->assertSame(409, $retry['status']);
        $this->assertContains('X-FetchIt-Refused: pending', $this->headers);
        $this->assertSame(1, $snippet->runs);
    }

    public function testAProofOfWorkRefusalSendsTheBitsAfterTheToken()
    {
        $this->modx->options['fetchit.protection.pow'] = 8;
        $snippet = $this->counted();

        $this->send($this->fetchit, $this->filled($this->token()));

        $this->assertSame(0, $snippet->runs);
        $this->assertCount(3, $this->headers);
        $this->assertStringStartsWith('X-FetchIt-Token: ', $this->headers[0]);
        $this->assertSame(['X-FetchIt-Refused: pow', 'X-FetchIt-Pow: 8'], array_slice($this->headers, 1));
    }

    public function testAUsedTokenFromThePageCacheSendsTheMinTimeAfterTheToken()
    {
        $this->pageCache();
        $this->counted();
        $post = $this->filled($this->token());
        $this->send($this->fetchit, $post, self::ACTION, '');

        $this->send($this->fetchit(), $post, self::ACTION, '');

        $this->assertCount(3, $this->headers);
        $this->assertStringStartsWith('X-FetchIt-Token: ', $this->headers[0]);
        $this->assertSame(['X-FetchIt-Refused: token', 'X-FetchIt-Min-Time: 3'], array_slice($this->headers, 1));
    }

    public function testAStoreFailureWhileRenewingTheTokenKeepsTheAnswer()
    {
        if (!extension_loaded('pdo_sqlite')) {
            $this->markTestSkipped('The failing counter is a trigger of SQLite, and pdo_sqlite is not loaded');
        }
        // The table of the db store, whose counters are strict; SQLite in memory
        // whatever FETCHIT_TEST_DSN says, for the trigger below.
        $this->modx->pdo = new PDO('sqlite::memory:');
        $this->modx->options['table_prefix'] = 'fetchit_test_';
        $this->modx->options['fetchit.protection.store'] = 'db';
        $this->modx->options['fetchit.protection.rate_limit'] = 10;
        $this->modx->options['fetchit.protection.rate_window'] = 600;
        $this->assertTrue((new FetchItDbStore($this->modx, function () {}))->install());
        $this->fetchit = $this->fetchit();
        $snippet = $this->counted();
        $post = $this->filled($this->token());
        $first = $this->send($this->fetchit, $post);
        // From now on every write to the table fails: SQLite compiles the body
        // of a trigger, which names a missing table, for each INSERT or UPDATE,
        // whatever its WHEN says. Reads still work. A retry that finds its
        // answer writes nothing before the counter of renew(), so the counter
        // is what fails here.
        foreach (['INSERT', 'UPDATE'] as $statement) {
            $this->modx->pdo->exec("CREATE TRIGGER no_counters_{$statement} BEFORE {$statement} ON fetchit_test_fetchit_store"
                . " WHEN NEW.k LIKE 'r:%' BEGIN SELECT 1 FROM no_counters; END");
        }

        $retry = $this->send($this->fetchit(), $post);

        $this->assertSame(1, $snippet->runs);
        $this->assertSame($first, $retry);
        $this->assertSame([], $this->headers);
        $this->assertLogged('failed on hit');
    }

    private function assertNotLogged($needle)
    {
        foreach (array_column($this->modx->logged, 1) as $message) {
            $this->assertStringNotContainsString($needle, $message);
        }
    }
}

/**
 * FetchIt with a guard of the test.
 */
class GuardedFetchIt extends FetchIt
{
    public function useGuard(FetchItGuard $guard)
    {
        $this->guard = $guard;
    }
}

/**
 * A guard whose answers to submissions are set by the test: a race of two
 * attempts, or a store that fails.
 */
class ScriptedGuard extends FetchItGuard
{
    /** @var bool false: loadAnswer() finds no answer */
    public $loads = true;

    /** @var string|null What claim() returns instead of taking the key */
    public $claimed;

    /** @var bool false: saveAnswer() fails */
    public $saves = true;

    public function loadAnswer($key)
    {
        return $this->loads ? parent::loadAnswer($key) : null;
    }

    public function claim($key)
    {
        return $this->claimed !== null ? $this->claimed : parent::claim($key);
    }

    public function saveAnswer($key, $json)
    {
        return $this->saves && parent::saveAnswer($key, $json);
    }
}
