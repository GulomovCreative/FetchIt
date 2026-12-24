<?php

use PHPUnit\Framework\TestCase;

class FetchItTest extends TestCase
{
    /** @var modX */
    private $modx;

    protected function setUp(): void
    {
        $this->modx = new modX();
        // The markup and the submissions of the protection: GuardTest.
        $this->modx->options['fetchit.protection'] = false;
        $_SESSION = [];
        // The "scripts requested" flag lives for one request, i.e. one test.
        $flag = new ReflectionProperty(FetchIt::class, 'scriptRequested');
        if (PHP_VERSION_ID < 80100) {
            $flag->setAccessible(true);
        }
        $flag->setValue(null, false);
    }

    protected function tearDown(): void
    {
        $_SESSION = [];
        if (session_id() !== '') {
            session_id('');
        }
    }

    private function fetchit(array $config = [])
    {
        return new FetchIt($this->modx, $config);
    }

    private function withSession()
    {
        session_id('phpunit');
    }

    private function decode($json)
    {
        return json_decode($json, true);
    }

    private function addSnippet($name, callable $handler)
    {
        return $this->modx->snippets[$name] = new FakeSnippet($name, $handler);
    }

    private function formit()
    {
        return $this->addSnippet('FormIt', function () {
            return '';
        });
    }

    // ------------------------------------------------------------ configuration

    public function testConstructorLoadsTheLexiconAndDerivesUrls()
    {
        $fetchit = $this->fetchit();

        $this->assertContains('fetchit:default', $this->modx->lexicon->loaded);
        $this->assertSame('/assets/components/fetchit/', $fetchit->config['assetsUrl']);
        $this->assertSame('/assets/components/fetchit/action.php', $fetchit->config['actionUrl']);
        $this->assertSame('/srv/core/components/fetchit/', $fetchit->config['corePath']);
    }

    public function testFrontendScriptDefaultsToTheShippedFile()
    {
        $fetchit = $this->fetchit();

        $this->assertSame('[[+assetsUrl]]js/fetchit.js', $fetchit->config['frontend_js']);
    }

    public function testSnippetPropertiesOverrideTheDefaults()
    {
        $fetchit = $this->fetchit(['actionUrl' => '/custom.php']);

        $this->assertSame('/custom.php', $fetchit->config['actionUrl']);
    }

    // ------------------------------------------------------------ form markup

    /**
     * The prepared chunk without data-fetchit-config, for the tests of the
     * other attributes.
     */
    private function prepare($chunk, $action)
    {
        return preg_replace('/ data-fetchit-config="[^"]*"/', '', $this->fetchit()->prepareForm($chunk, $action));
    }

    private function formConfig($html)
    {
        $this->assertSame(1, preg_match('/ data-fetchit-config="([^"]*)"/', $html, $match), $html);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true);
    }

    public function testFormCarriesItsConfig()
    {
        $this->modx->resource = new FakeResource(7);
        $fetchit = $this->fetchit(['actionUrl' => '[[+assetsUrl]]action.php']);

        $html = $fetchit->prepareForm('<form class="f">', 'abc');

        $this->assertStringContainsString(' method="post" data-fetchit="abc" data-fetchit-config="', $html);
        $this->assertSame($fetchit->clientConfig('abc'), $this->formConfig($html));
        $this->assertSame('abc', $this->formConfig($html)['action']);
        $this->assertSame(7, $this->formConfig($html)['pageId']);
    }

    public function testConfigOfTheChunkIsReplaced()
    {
        $html = $this->fetchit()->prepareForm('<form data-fetchit-config=\'{"action":"x"}\' class="f">', 'abc');

        $this->assertSame(1, substr_count($html, 'data-fetchit-config'));
        $this->assertSame('abc', $this->formConfig($html)['action']);
    }

    public function testConfigSurvivesQuotesAndMarkup()
    {
        $this->modx->lexicon->entries['fetchit_err_request'] = 'Не удалось "отправить" <форму> & всё';

        $html = $this->fetchit()->prepareForm('<form>', 'abc');

        $this->assertStringNotContainsString('<форму>', $html);
        $this->assertSame('Не удалось "отправить" <форму> & всё', $this->formConfig($html)['requestErrorMessage']);
    }

    public function testConfigKeepsWorkingWithBrokenUtf8()
    {
        $this->modx->lexicon->entries['fetchit_err_request'] = "Broken \xB1 text";

        $html = $this->fetchit()->prepareForm('<form>', 'abc');

        $this->assertSame("Broken \u{FFFD} text", $this->formConfig($html)['requestErrorMessage']);
        $this->assertSame([], $this->modx->logged);
    }

    public function testConfigThatCannotBeEncodedIsLogged()
    {
        $this->modx->resource = new FakeResource(INF);

        $html = $this->fetchit()->prepareForm('<form>', 'abc');

        $this->assertStringContainsString(' data-fetchit-config=""', $html);
        $this->assertLogged('Could not encode the config of the form abc');
    }

    public function testConfigHasNoTagsForTheParsers()
    {
        // The page output may go through the MODX parser and Fenom again.
        $this->modx->lexicon->entries['fetchit_err_request'] = 'Try [[*pagetitle]] {$x}';

        $html = $this->fetchit()->prepareForm('<form>', 'abc');
        preg_match('/ data-fetchit-config="([^"]*)"/', $html, $match);

        $this->assertDoesNotMatchRegularExpression('/[\[\]{}]/', $match[1]);
        $this->assertSame('Try [[*pagetitle]] {$x}', $this->formConfig($html)['requestErrorMessage']);
    }

    public function testFormGetsPostMethodAndActionKey()
    {
        $html = $this->prepare('<form class="f"><input name="a"></form>', 'abc');

        $this->assertSame('<form class="f" method="post" data-fetchit="abc"><input name="a"></form>', $html);
    }

    public function testExistingMethodIsReplaced()
    {
        $html = $this->prepare("<form method='get' class=\"f\">", 'abc');

        $this->assertSame('<form class="f" method="post" data-fetchit="abc">', $html);
    }

    public function testExistingActionKeyIsReplacedKeepingOtherAttributes()
    {
        $html = $this->prepare('<form id="x" data-fetchit="old" class="f">', 'abc');

        $this->assertSame('<form id="x" class="f" method="post" data-fetchit="abc">', $html);
    }

    public function testAttributesOfNestedElementsAreLeftAlone()
    {
        $html = $this->prepare(
            '<form class="f"><button formmethod="get" data-fetchit="keep">Go</button></form>',
            'abc'
        );

        $this->assertSame(
            '<form class="f" method="post" data-fetchit="abc"><button formmethod="get" data-fetchit="keep">Go</button></form>',
            $html
        );
    }

    public function testFormTagIsFoundInAnyCaseButNotInLookalikes()
    {
        $html = $this->prepare("<FORM\n  action=\"/x\"><form-field></form-field></FORM>", 'abc');

        $this->assertSame("<FORM\n  action=\"/x\" method=\"post\" data-fetchit=\"abc\"><form-field></form-field></FORM>", $html);
    }

    public function testGreaterThanInsideAValueDoesNotEndTheTag()
    {
        $html = $this->prepare(
            '<form x-data="{ step: 1 }" @submit="step > 1 && send()" onsubmit=\'return a>b\' class="f">',
            'abc'
        );

        $this->assertSame(
            '<form x-data="{ step: 1 }" @submit="step > 1 && send()" onsubmit=\'return a>b\' class="f" method="post" data-fetchit="abc">',
            $html
        );
    }

    public function testAttributeNamesInsideValuesAreLeftAlone()
    {
        $html = $this->prepare('<form class="a method=get" title=\'data-fetchit="x"\'>', 'abc');

        $this->assertSame('<form class="a method=get" title=\'data-fetchit="x"\' method="post" data-fetchit="abc">', $html);
    }

    public function testBareAndUnquotedAttributesAreReplaced()
    {
        $html = $this->prepare('<form data-fetchit METHOD=GET class=f>', 'abc');

        $this->assertSame('<form class=f method="post" data-fetchit="abc">', $html);
    }

    public function testPcreFailureLeavesTheChunkAsItWasAndIsLogged()
    {
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $chunk = '<form class="f" id="x"><input></form>';
            $html = $this->fetchit()->prepareForm($chunk, 'abc');
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }

        $this->assertSame($chunk, $html);
        $this->assertLogged('Could not prepare the form');
    }

    public function testEveryFormInTheChunkIsPrepared()
    {
        $html = $this->fetchit()->prepareForm('<form></form><form></form>', 'abc');

        $this->assertSame(2, substr_count($html, 'data-fetchit="abc"'));
    }

    public function testTheSecondFormOfTheChunkGetsTheConfigToo()
    {
        $html = $this->fetchit()->prepareForm('<form id="a"></form><form id="b"></form>', 'abc');

        $this->assertSame(1, preg_match('#<form id="b"[^>]*data-fetchit-config="([^"]+)"#', $html, $match), $html);
        $this->assertSame('abc', json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true)['action']);
    }

    // ------------------------------------------------------ action properties

    /**
     * session_id() cannot change once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testPropertiesGoToTheSessionWhenThereIsOne()
    {
        $this->withSession();
        $fetchit = $this->fetchit();

        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $this->assertSame(['snippet' => 'FormIt'], $_SESSION['FetchIt']['abc']);
        $this->assertSame([], $this->modx->cacheManager->items);
        $this->assertSame(['snippet' => 'FormIt'], $fetchit->loadActionProperties('abc'));
    }

    public function testPropertiesGoToTheCacheWithoutASession()
    {
        $fetchit = $this->fetchit();

        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $this->assertSame(['snippet' => 'FormIt'], $this->modx->cacheManager->items['fetchit/props_abc']);
        $this->assertSame(['snippet' => 'FormIt'], $fetchit->loadActionProperties('abc'));
    }

    /**
     * session_id() cannot change once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testObjectsAreStrippedBeforeStoring()
    {
        // #17: a PDO handle in the properties broke session serialization.
        $this->withSession();
        $fetchit = $this->fetchit();

        $fetchit->storeActionProperties('abc', [
            'snippet' => 'FormIt',
            'pdo' => new stdClass(),
            'stream' => fopen('php://memory', 'r'),
        ]);

        $this->assertSame(['snippet' => 'FormIt'], $_SESSION['FetchIt']['abc']);
    }

    /**
     * session_id() cannot change once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTheSessionKeepsTheFormsShownLast()
    {
        $this->withSession();
        foreach (range(1, FetchIt::SESSION_FORMS) as $i) {
            $_SESSION['FetchIt']['form' . $i] = ['snippet' => 'FormIt'];
        }

        // Shown again, form1 is the newest; the new form pushes out form2.
        $this->fetchit()->storeActionProperties('form1', ['snippet' => 'FormIt']);
        $this->fetchit()->storeActionProperties('new', ['snippet' => 'FormIt']);

        $this->assertCount(FetchIt::SESSION_FORMS, $_SESSION['FetchIt']);
        $this->assertArrayNotHasKey('form2', $_SESSION['FetchIt']);
        $this->assertSame(['form3', 'form1', 'new'], [
            array_keys($_SESSION['FetchIt'])[0],
            array_keys($_SESSION['FetchIt'])[FetchIt::SESSION_FORMS - 2],
            array_keys($_SESSION['FetchIt'])[FetchIt::SESSION_FORMS - 1],
        ]);
    }

    /**
     * session_id() cannot change once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testEveryFormOfOnePageStaysInTheSession()
    {
        // E.g. a catalog with a form in every card: all of them must work.
        $this->withSession();
        $_SESSION['FetchIt']['old'] = ['snippet' => 'FormIt'];

        foreach (range(1, FetchIt::SESSION_FORMS + 10) as $i) {
            $this->fetchit()->storeActionProperties('form' . $i, ['snippet' => 'FormIt']);
        }

        $this->assertCount(FetchIt::SESSION_FORMS + 10, $_SESSION['FetchIt']);
        $this->assertArrayHasKey('form1', $_SESSION['FetchIt']);
        $this->assertArrayNotHasKey('old', $_SESSION['FetchIt']);
    }

    public function testUnknownActionHasNoProperties()
    {
        $this->assertNull($this->fetchit()->loadActionProperties('missing'));
    }

    // ---------------------------------------------------------------- process

    public function testUnknownActionIsAnError()
    {
        $response = $this->decode($this->fetchit()->process('missing'));

        $this->assertFalse($response['success']);
        $this->assertSame('fetchit_err_action_nf', $response['message']);
    }

    public function testMissingSnippetIsAnError()
    {
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Nope']);

        $response = $this->decode($fetchit->process('abc'));

        $this->assertFalse($response['success']);
        $this->assertSame('Snippet "Nope" not found', $response['message']);
    }

    public function testCustomSnippetGetsMergedPropertiesAndItsOutputIsReturned()
    {
        $snippet = $this->addSnippet('Handler', function () {
            return '{"success":true}';
        });
        $snippet->properties = ['a' => 'default', 'b' => 'default', 'c' => 'default'];
        $snippet->propertySets = ['set' => ['b' => 'set', 'c' => 'set']];
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler@set', 'c' => 'call']);

        $output = $fetchit->process('abc', ['email' => 'a@b.c']);

        $this->assertSame('{"success":true}', $output);
        $this->assertSame('default', $snippet->received['a']);
        $this->assertSame('set', $snippet->received['b']);
        $this->assertSame('call', $snippet->received['c']);
        $this->assertSame(['email' => 'a@b.c'], $snippet->received['fields']);
        $this->assertFalse($snippet->_cacheable);
        $this->assertFalse($snippet->_processed);
    }

    public function testUnknownPropertySetIsLoggedAndIgnored()
    {
        // A typo in &snippet=`Handler@set` threw a TypeError on PHP 8.
        $snippet = $this->addSnippet('Handler', function () {
            return '{"success":true}';
        });
        $snippet->properties = ['a' => 'default'];
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler@typo']);

        $this->assertSame('{"success":true}', $fetchit->process('abc', []));
        $this->assertSame('default', $snippet->received['a']);
        $this->assertLogged('typo');
    }

    // ----------------------------------------------------------------- FormIt

    private function processFormIt(array $properties, array $fields)
    {
        $this->formit();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', array_merge(['snippet' => 'FormIt'], $properties));

        return $this->decode($fetchit->process('abc', $fields));
    }

    public function testFormItFieldErrorsComeFromPlaceholders()
    {
        $this->modx->placeholders['fi.error.email'] = '<span class="error">Required</span>';
        $this->modx->placeholders['fi.validation_error_message'] = 'Fix the form';

        $response = $this->processFormIt([], ['name' => 'Ann', 'email' => '']);

        $this->assertFalse($response['success']);
        $this->assertSame('Fix the form', $response['message']);
        $this->assertSame(['email' => 'Required'], $response['data']);
    }

    public function testFormItErrorsOfFieldsThatWereNotSentFailTheForm()
    {
        // As an unticked required checkbox.
        $snippet = $this->formit();
        $snippet->onProcess = function () {
            $this->modx->setPlaceholder('fi.error.agree', 'Required');
        };
        // Of another form of the page with the same prefix.
        $this->modx->placeholders['fi.error.phone'] = 'Wrong phone';
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $response = $this->decode($fetchit->process('abc', ['name' => 'Ann']));

        $this->assertFalse($response['success']);
        $this->assertSame(['agree' => 'Required'], $response['data']);
    }

    public function testBlankFormItErrorsAreIgnored()
    {
        // #14: FormIt leaves whitespace in error placeholders of valid fields.
        $this->modx->placeholders['fi.error.email'] = " \n ";
        $this->modx->placeholders['fi.error.name'] = '<span class="error"> </span>';

        $response = $this->processFormIt([], ['name' => 'Ann', 'email' => 'a@b.c']);

        $this->assertTrue($response['success']);
    }

    public function testNonBreakingSpaceIsBlankToo()
    {
        $this->modx->placeholders['fi.error.email'] = '<span class="error">&nbsp;</span>';

        $response = $this->processFormIt([], ['email' => 'a@b.c']);

        $this->assertTrue($response['success']);
    }

    public function testBlankValidationMessageFallsBackToTheLexicon()
    {
        $this->modx->placeholders['fi.error.email'] = 'Required';
        $this->modx->placeholders['fi.validation_error_message'] = ' ';

        $response = $this->processFormIt([], ['email' => '']);

        $this->assertSame('fetchit_err_has_errors', $response['message']);
    }

    public function testRecaptchaErrorsAreReportedUnderOneKey()
    {
        $this->modx->placeholders['fi.error.recaptchav3_error'] = 'Robot';

        $response = $this->processFormIt([], ['email' => 'a@b.c']);

        $this->assertSame(['recaptcha' => 'Robot'], $response['data']);
    }

    public function testCustomPlaceholderPrefix()
    {
        $this->modx->placeholders['form.error.email'] = 'Required';
        $this->modx->placeholders['fi.error.email'] = 'Ignored';

        $response = $this->processFormIt(['placeholderPrefix' => 'form.'], ['email' => '']);

        $this->assertSame(['email' => 'Required'], $response['data']);
    }

    public function testSuccessMessageFromTheSnippetCallWins()
    {
        // #5, #11
        $this->modx->placeholders['fi.successMessage'] = 'From FormIt';

        $response = $this->processFormIt(['successMessage' => 'From the call'], ['email' => 'a@b.c']);

        $this->assertTrue($response['success']);
        $this->assertSame('From the call', $response['message']);
    }

    public function testSuccessMessageFallsBackToThePlaceholderThenTheLexicon()
    {
        $this->modx->placeholders['fi.successMessage'] = 'From FormIt';
        $this->assertSame('From FormIt', $this->processFormIt([], [])['message']);

        $this->modx->placeholders = [];
        $this->assertSame('fetchit_success_submit', $this->processFormIt([], [])['message']);
    }

    // --------------------------------------------------------------- responses

    public function testResponsesCanBeArrays()
    {
        $fetchit = $this->fetchit(['json_response' => false]);

        $this->assertSame(
            ['success' => true, 'message' => 'Done', 'data' => ['id' => 1]],
            $fetchit->success('Done', ['id' => 1])
        );
        $this->assertSame(
            ['success' => false, 'message' => 'Snippet "X" not found', 'data' => []],
            $fetchit->error('fetchit_err_snippet_nf', [], ['name' => 'X'])
        );
    }

    // ------------------------------------------------------------------ scripts

    public function testClientConfig()
    {
        $this->modx->resource = new FakeResource(7);
        $this->modx->options['fetchit.frontend.input.invalid.class'] = "  is-invalid \n  error ";
        $this->modx->options['fetchit.frontend.custom.invalid.class'] = '';
        $fetchit = $this->fetchit(['actionUrl' => '[[+assetsUrl]]action.php']);

        $config = $fetchit->clientConfig('abc');

        $this->assertSame('abc', $config['action']);
        $this->assertSame('/assets/components/fetchit/action.php', $config['actionUrl']);
        $this->assertSame('is-invalid error', $config['inputInvalidClass']);
        $this->assertSame(7, $config['pageId']);
        $this->assertTrue($config['clearFieldsOnSuccess']);
        $this->assertSame('fetchit_err_request', $config['requestErrorMessage']);
    }

    public function testClientConfigTurnsTheStateOfTheFormOnByDefault()
    {
        $config = $this->fetchit()->clientConfig('abc');

        $this->assertTrue($config['formState']);
        $this->assertTrue($config['ariaBusy']);
    }

    public function testClientConfigFocusesTheFirstErrorUnlessTurnedOff()
    {
        $this->assertTrue($this->fetchit()->clientConfig('abc')['focusError']);
        $this->assertFalse($this->fetchit(['focusError' => '0'])->clientConfig('abc')['focusError']);
    }

    public function testClientConfigTurnsTheStateOfTheFormOff()
    {
        $config = $this->fetchit(['formState' => '0', 'ariaBusy' => 0])->clientConfig('abc');

        $this->assertFalse($config['formState']);
        $this->assertFalse($config['ariaBusy']);
    }

    public function testLoadScriptRegistersNothingInline()
    {
        $this->fetchit()->loadScript('abc');

        $this->assertSame([], $this->modx->htmlBlocks);
    }

    private function render($html, array $options = [], $requested = true)
    {
        $this->modx->options = array_merge($this->modx->options, [
            'fetchit.frontend.js' => '[[+assetsUrl]]js/fetchit.js',
            'fetchit.frontend.default.notifier' => false,
        ], $options);
        if ($requested) {
            $this->fetchit()->loadScript('abc');
        }
        $this->modx->resource = new FakeResource(1);
        $this->modx->resource->_output = $html;
        $this->fetchit()->registerScript();

        return $this->modx->resource->_output;
    }

    public function testScriptGoesBeforeTheFirstScriptInHead()
    {
        $html = $this->render("<html><head>\n<title>T</title>\n<script src=\"/app.js\"></script>\n</head><body></body></html>");

        $this->assertMatchesRegularExpression(
            '#<meta name="fetchit" data-class="FetchIt" content="[^"]+">\s*<script src="/assets/components/fetchit/js/fetchit\.js\?v=[^"]+" defer></script>\s*<script src="/app\.js">#',
            $html
        );
    }

    public function testScriptGoesBeforeTheEndOfHeadWithoutOtherScripts()
    {
        $html = $this->render('<html><head><title>T</title></head><body></body></html>');

        $this->assertMatchesRegularExpression('#fetchit\.js\?v=[^"]+" defer></script>\n</head>#', $html);
    }

    public function testTheNotifierNeedsNoFilesOfItsOwn()
    {
        // It is part of fetchit.js; Notyf used to come as two more files.
        $html = $this->render('<html><head></head><body></body></html>', [
            'fetchit.frontend.default.notifier' => true,
        ]);

        $this->assertSame(1, substr_count($html, '<script'));
        $this->assertStringNotContainsString('<link', $html);
    }

    private function scriptConfig()
    {
        return $this->fetchit()->clientConfig('abc');
    }

    public function testTheScriptGetsTheNotifierAndItsCloseLabel()
    {
        $this->modx->options['fetchit.frontend.default.notifier'] = true;
        $this->modx->lexicon->entries['fetchit_notifier_close'] = 'Закрыть';

        $config = $this->scriptConfig();

        $this->assertTrue($config['defaultNotifier']);
        $this->assertSame('Закрыть', $config['notifierCloseLabel']);
    }

    public function testWithoutTheLexiconEntryTheScriptLabelsTheButtonItself()
    {
        // MODX gives the key back; the button would be read as "fetchit_notifier_close".
        $this->modx->options['fetchit.frontend.default.notifier'] = true;

        $this->assertSame('', $this->scriptConfig()['notifierCloseLabel']);
    }

    public function testNoCloseLabelWithoutTheNotifier()
    {
        $this->modx->options['fetchit.frontend.default.notifier'] = false;
        $this->modx->lexicon->entries['fetchit_notifier_close'] = 'Закрыть';

        $config = $this->scriptConfig();

        $this->assertFalse($config['defaultNotifier']);
        $this->assertSame('', $config['notifierCloseLabel']);
    }

    public function testNothingIsInjectedWhenTheSnippetDidNotRun()
    {
        $page = '<html><head></head><body></body></html>';

        $this->assertSame($page, $this->render($page, [], false));
    }

    private function scriptSnippet()
    {
        $modx = $this->modx;
        $scriptProperties = [];

        return include MODX_CORE_PATH . 'components/fetchit/elements/snippets/fetchitscript.php';
    }

    public function testScriptSnippetAsksForTheScriptsAndLeavesOnlyItsMarker()
    {
        $marker = $this->scriptSnippet();

        $this->assertSame(FetchIt::SCRIPT_MARKER, $marker);
        $html = $this->render("<html><head></head><body>{$marker}</body></html>", [], false);
        // Asked for twice, by the call and by its marker: added once.
        $this->assertSame(1, substr_count($html, 'js/fetchit.js'));
        $this->assertStringNotContainsString($marker, $html);
    }

    public function testAnUncachedScriptSnippetWorksWithoutItsMarker()
    {
        // An output filter escaped it, or another plugin stripped it.
        $this->scriptSnippet();

        $html = $this->render('<html><head></head><body></body></html>', [], false);

        $this->assertStringContainsString('js/fetchit.js', $html);
    }

    public function testACachedScriptSnippetIsFoundByItsMarker()
    {
        // The snippet ran when the page was cached, not in this request.
        $marker = FetchIt::SCRIPT_MARKER;

        $html = $this->render("<html><head></head><body>{$marker}<div>{$marker}</div></body></html>", [], false);

        $this->assertSame(1, substr_count($html, 'js/fetchit.js'));
        $this->assertStringNotContainsString($marker, $html);
    }

    public function testTheMarkerIsTakenOutOfAFragment()
    {
        $html = $this->render('<div class="modal">' . FetchIt::SCRIPT_MARKER . '</div>', [], false);

        $this->assertSame('<div class="modal"></div>', $html);
        $this->assertLogged('has no <head> or <body>');
    }

    public function testTheMarkerIsTakenOutOfAPageWithoutHead()
    {
        $html = $this->render('<body>' . FetchIt::SCRIPT_MARKER . '<form></form></body>', [], false);

        $this->assertSame('<body><form></form></body>', $html);
        $this->assertLogged('no <head>');
    }

    public function testNoPageOutputIsLoggedWhenTheScriptWasAskedFor()
    {
        $this->fetchit()->loadScript();
        $this->modx->resource = null;

        $this->fetchit()->registerScript();

        $this->assertLogged('has no page output');
    }

    public function testScriptIsAddedThroughAResourceWrapper()
    {
        $this->modx->options = array_merge($this->modx->options, [
            'fetchit.frontend.js' => '[[+assetsUrl]]js/fetchit.js',
            'fetchit.frontend.default.notifier' => false,
        ]);
        $this->fetchit()->loadScript('abc');
        $this->modx->resource = new FakeWrappedResource(new FakeResource(1));
        $this->modx->resource->_output = '<html><head></head><body><form></form></body></html>';

        $this->fetchit()->registerScript();

        $this->assertStringContainsString('/js/fetchit.js?v=4.0.0" defer></script>', $this->modx->resource->_output);
    }

    public function testMarkerIsRemovedThroughAResourceWrapperWithoutAHead()
    {
        $this->fetchit()->loadScript('abc');
        $this->modx->resource = new FakeWrappedResource(new FakeResource(1));
        $this->modx->resource->_output = '<div class="modal">' . FetchIt::SCRIPT_MARKER . '</div>';

        $this->fetchit()->registerScript();

        $this->assertSame('<div class="modal"></div>', $this->modx->resource->_output);
    }

    public function testNoPageOutputIsNothingForOtherPages()
    {
        $this->modx->resource = new FakeResource(1);
        $this->modx->resource->_output = null;

        $this->fetchit()->registerScript();

        $this->assertNull($this->modx->resource->_output);
        $this->assertSame([], $this->modx->logged);
    }

    public function testScriptsAreAddedWithoutASession()
    {
        // Sites with anonymous sessions off got no script at all.
        $this->assertSame('', session_id());

        $html = $this->render('<html><head></head><body></body></html>');

        $this->assertStringContainsString('js/fetchit.js', $html);
    }

    public function testScriptsAreAddedOncePerRequest()
    {
        $this->render('<html><head></head><body></body></html>');

        $page = '<html><head></head><body></body></html>';
        $this->assertSame($page, $this->render($page, [], false));
    }

    public function testHeadWithAttributesOrInUpperCase()
    {
        $html = $this->render('<HTML><HEAD prefix="og: x"><SCRIPT src="/a.js"></SCRIPT></HEAD></HTML>');

        $this->assertMatchesRegularExpression('#<HEAD prefix="og: x"><meta name="fetchit" data-class="FetchIt" content="[^"]+">\s*<script src="[^"]+fetchit\.js[^"]*" defer></script>\s*<SCRIPT src="/a\.js">#', $html);
    }

    public function testScriptsInTheBodyDoNotCount()
    {
        $html = $this->render('<html><head><title>T</title></head><body><script src="/b.js"></script></body></html>');

        $this->assertMatchesRegularExpression('#fetchit\.js[^"]*" defer></script>\s*</head>#', $html);
    }

    /**
     * @dataProvider fragments
     */
    public function testFragmentIsLeftAloneWithANote($fragment)
    {
        $this->assertSame($fragment, $this->render($fragment));
        $this->assertSame([], array_filter($this->modx->logged, function ($entry) {
            return $entry[0] <= modX::LOG_LEVEL_WARN;
        }));
        $this->assertLogged('[[!FetchItScript]]');
    }

    public function fragments()
    {
        return [
            'a form' => ['<form method="post" data-fetchit="abc"></form>'],
            'a header' => ['<header>Menu</header><form></form>'],
            'a table' => ['<table><tbody><tr><td><form></form></td></tr></tbody></table>'],
        ];
    }

    /**
     * A pattern used before is cached with JIT; a process of its own
     * compiles it without.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testPcreFailureOnThePageIsLogged()
    {
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $page = str_repeat('<div>', 50) . '<form></form>';
            $html = $this->render($page);
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }

        $this->assertSame($page, $html);
        $this->assertLogged('Could not add the script');
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testTheMarkerIsTakenOutWhenThePageCannotBeRead()
    {
        $limit = ini_get('pcre.backtrack_limit');
        $jit = ini_get('pcre.jit');
        ini_set('pcre.jit', '0');
        ini_set('pcre.backtrack_limit', '1');
        try {
            $page = str_repeat('<div>', 50) . '<form></form>';
            $html = $this->render($page . FetchIt::SCRIPT_MARKER, [], false);
        } finally {
            ini_set('pcre.backtrack_limit', $limit);
            ini_set('pcre.jit', $jit);
        }

        $this->assertSame($page, $html);
        $this->assertLogged('Could not add the script');
    }

    public function testBodyWithoutHeadIsStillLogged()
    {
        $page = '<body><form></form></body>';

        $this->assertSame($page, $this->render($page));
        $this->assertLogged('no <head>');
    }

    public function testScriptThatIsNotJavaScriptIsLogged()
    {
        $page = '<html><head></head><body></body></html>';

        $this->assertSame($page, $this->render($page, ['fetchit.frontend.js' => '/assets/app.css']));
        $this->assertLogged('fetchit.frontend.js');
    }

    public function testVersionKeepsTheQueryStringAndFragment()
    {
        $html = $this->render('<html><head></head></html>', ['fetchit.frontend.js' => '/assets/forms.js?x=1#top']);

        $this->assertMatchesRegularExpression('#src="/assets/forms\.js\?x=1&v=[^"\#]+\#top"#', $html);
    }

    private function bootstrap($html)
    {
        $this->assertSame(1, preg_match('#<script>\n.*?</script>#s', $html, $match), $html);

        return $match[0];
    }

    public function testTheBootstrapIsTheOneTheScriptTestsRun()
    {
        // tests/js/fetchit.test.ts runs this file in a browser environment.
        $html = $this->render('<html><head></head><body></body></html>', ['fetchit.frontend.js.classname' => 'Forms']);

        $this->assertSame(
            trim(file_get_contents(dirname(__DIR__) . '/fixtures/bootstrap.html')),
            $this->bootstrap($html)
        );
    }

    public function testThePageStartsTheObserverOnce()
    {
        $this->fetchit()->loadScript('abc');
        $this->fetchit()->loadScript('def');

        $html = $this->render('<html><head></head><body></body></html>');

        $this->assertSame(1, substr_count($html, '<script'), 'no inline code for a Content-Security-Policy to block');
        $this->assertSame(['defaultNotifier' => false, 'notifierCloseLabel' => ''], $this->options($html));
    }

    private function options($html)
    {
        $this->assertSame(1, preg_match('#<meta name="fetchit" data-class="[^"]*" content="([^"]*)">#', $html, $match), $html);

        return json_decode(html_entity_decode($match[1], ENT_QUOTES, 'UTF-8'), true);
    }

    public function testTheMinifiedScriptStartsTheFormsItself()
    {
        $html = $this->render('<html><head></head></html>', ['fetchit.frontend.js' => '[[+assetsUrl]]js/fetchit.min.js?x=1']);

        $this->assertSame(1, substr_count($html, '<script'));
    }

    public function testAScriptOfTheSiteIsStartedByInlineCode()
    {
        // It may be a copy of FetchIt that does not read the options.
        $html = $this->render('<html><head></head></html>', ['fetchit.frontend.js' => '/assets/forms.js']);

        $this->assertStringContainsString('try { FetchItClass = FetchIt; }', $this->bootstrap($html));
        $this->assertSame(['defaultNotifier' => false, 'notifierCloseLabel' => ''], $this->options($html));
    }

    public function testTheInlineCodeFollowsTheOptionsItTakesOut()
    {
        $html = $this->render('<html><head></head><body></body></html>', ['fetchit.frontend.js.classname' => 'Forms']);

        $this->assertMatchesRegularExpression(
            '#<meta name="fetchit" data-class="Forms" content="[^"]+">\s*<script src="[^"]+" defer></script>\s*<script>\ndocument\.querySelectorAll#',
            $html
        );
    }

    public function testSpacesAroundTheClassNameAreIgnored()
    {
        $html = $this->render('<html><head></head></html>', ['fetchit.frontend.js.classname' => ' FetchIt ']);

        $this->assertSame(1, substr_count($html, '<script'));
        $this->assertStringContainsString('data-class="FetchIt"', $html);
    }

    public function testTheBootstrapUsesTheConfiguredClassName()
    {
        $html = $this->render('<html><head></head><body></body></html>', ['fetchit.frontend.js.classname' => 'App.Forms']);

        // A window property, a top-level "class" declaration or a dotted
        // name, and no exception when the script is missing.
        $this->assertStringContainsString('try { FetchItClass = App.Forms; } catch (e) { missing = e; }', $this->bootstrap($html));
        $this->assertStringContainsString("console.error('FetchIt: App.Forms is not loaded;", $this->bootstrap($html));
        // For the script, when a Content-Security-Policy blocks the code.
        $this->assertStringContainsString('data-class="App.Forms"', $html);
    }

    public function testTheBootstrapGetsTheNotifier()
    {
        $this->modx->lexicon->entries['fetchit_notifier_close'] = 'Закрыть';

        $html = $this->render('<html><head></head><body></body></html>', [
            'fetchit.frontend.default.notifier' => true,
            'fetchit.frontend.js.classname' => 'Forms',
        ]);

        $this->assertStringContainsString('"defaultNotifier":true', $this->bootstrap($html));
        $this->assertStringContainsString(json_encode('Закрыть'), $this->bootstrap($html));
        $this->assertSame(['defaultNotifier' => true, 'notifierCloseLabel' => 'Закрыть'], $this->options($html));
    }

    /**
     * @dataProvider labelsWithTags
     */
    public function testACloseLabelCannotEndTheBootstrap($label)
    {
        $this->modx->lexicon->entries['fetchit_notifier_close'] = $label;

        $html = $this->render('<html><head></head><body></body></html>', [
            'fetchit.frontend.default.notifier' => true,
            'fetchit.frontend.js.classname' => 'Forms',
        ]);

        // "<!--<script" would keep the parser in the script past its end.
        $this->assertStringNotContainsString('<!--', $html);
        // The script of FetchIt and the bootstrap, nothing more.
        $this->assertSame(2, substr_count($html, '</script>'));
        $this->assertSame(1, preg_match('#const options = (\{.*?\});#', $this->bootstrap($html), $options));
        $this->assertSame($label, json_decode($options[1], true)['notifierCloseLabel']);
        $this->assertSame($label, $this->options($html)['notifierCloseLabel']);
    }

    public function labelsWithTags()
    {
        return [
            'an end tag' => ['</script><script>alert(1)</script>'],
            'a comment' => ['<!--<script>'],
            'quotes' => ['"Закрыть" & \'x\''],
        ];
    }

    private function assertLogged($needle)
    {
        $messages = array_column($this->modx->logged, 1);
        foreach ($messages as $message) {
            if (strpos($message, $needle) !== false) {
                $this->addToAssertionCount(1);

                return;
            }
        }
        $this->fail("Nothing logged about \"{$needle}\": " . json_encode($messages));
    }


    /**
     * What FormIt 5.2+ does on a page view: keeps its properties for its
     * own action.php and links formit.js.
     */
    private function formItWithAjax($token)
    {
        $this->modx->options['formit.frontend_js'] = 'js/web/formit.js';

        return $this->addSnippet('FormIt', function ($properties) use ($token) {
            $prefix = isset($properties['placeholderPrefix']) ? $properties['placeholderPrefix'] : 'fi.';
            $_SESSION['formit'][$token] = $properties;
            $this->modx->cacheManager->set('formit/props_' . $token, $properties);
            $this->modx->setPlaceholder($prefix . 'ajaxToken', $token);
            $this->modx->regClientScript('/assets/components/formit/js/web/formit.js');
            $this->modx->regClientScript('<script>Object.assign(FormIt,{"actionUrl":"/assets/components/formit/action.php"});</script>', true);

            return '';
        });
    }

    public function testTheAjaxModeOfFormItIsTurnedOff()
    {
        $token = str_repeat('ab', 16);
        $this->formItWithAjax($token);
        $this->modx->regClientScript('/assets/site.js');
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt', 'placeholderPrefix' => 'form.']);

        $fetchit->process('abc', []);

        $this->assertArrayNotHasKey($token, $_SESSION['formit'], 'No properties for the action.php of FormIt in the session');
        $this->assertArrayNotHasKey('formit/props_' . $token, $this->modx->cacheManager->items, 'nor in the cache');
        $this->assertArrayNotHasKey('form.ajaxToken', $this->modx->placeholders);
        $this->assertSame(['<script src="/assets/site.js"></script>'], $this->modx->jscripts, 'formit.js is not linked; other scripts stay');
        $this->assertSame(['/assets/site.js' => true], $this->modx->loadedjscripts);
    }

    public function testFormItJsLinkedBeforeByAnotherFormStays()
    {
        // A FormIt form of its own on the same page, called before FetchIt.
        $this->modx->regClientScript('/assets/components/formit/js/web/formit.js');
        $this->formItWithAjax(str_repeat('cd', 16));
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $fetchit->process('abc', []);

        $this->assertSame(['<script src="/assets/components/formit/js/web/formit.js"></script>'], $this->modx->jscripts);
        $this->assertArrayNotHasKey('fi.ajaxToken', $this->modx->placeholders);
    }

    public function testFormItWithoutAjaxIsLeftAlone()
    {
        // FormIt before 5.2.
        $this->addSnippet('FormIt', function () {
            $this->modx->setPlaceholder('fi.name', 'Ann');

            return '';
        });
        $this->modx->regClientScript('/assets/site.js');
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $fetchit->process('abc', []);

        $this->assertSame('Ann', $this->modx->placeholders['fi.name']);
        $this->assertSame(['<script src="/assets/site.js"></script>'], $this->modx->jscripts);
    }

    public function testAFormItFormOnTheSamePageKeepsItsAjaxMode()
    {
        // [[!FormIt]] of its own before the FetchIt call, with the same prefix.
        $theirs = str_repeat('ef', 16);
        $_SESSION['formit'][$theirs] = ['hooks' => 'email'];
        $this->modx->cacheManager->items['formit/props_' . $theirs] = ['hooks' => 'email'];
        $this->modx->setPlaceholder('fi.ajaxToken', $theirs);
        $this->formItWithAjax(str_repeat('01', 16));
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $fetchit->process('abc', []);

        $this->assertSame($theirs, $this->modx->placeholders['fi.ajaxToken'], 'Their form still gets its token');
        $this->assertSame(['hooks' => 'email'], $_SESSION['formit'][$theirs]);
        $this->assertSame(['hooks' => 'email'], $this->modx->cacheManager->items['formit/props_' . $theirs]);
        $this->assertSame([$theirs], array_keys($_SESSION['formit']), 'Only theirs is kept');
    }

    public function testASubmissionLeavesTheTokenOfAnotherFormItFormAlone()
    {
        // On a submission FormIt stores nothing and sets no token: the
        // placeholder still holds the token of the other form.
        $theirs = str_repeat('ef', 16);
        $_SESSION['formit'][$theirs] = ['hooks' => 'email'];
        $this->modx->cacheManager->items['formit/props_' . $theirs] = ['hooks' => 'email'];
        $this->modx->setPlaceholder('fi.ajaxToken', $theirs);
        $this->addSnippet('FormIt', function () {
            return '';
        });
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $fetchit->process('abc', ['email' => 'ann@example.com']);

        $this->assertSame($theirs, $this->modx->placeholders['fi.ajaxToken']);
        $this->assertArrayHasKey($theirs, $_SESSION['formit']);
        $this->assertArrayHasKey('formit/props_' . $theirs, $this->modx->cacheManager->items);
    }

    public function testFormItJsIsLinkedAgainByAFormItFormAfterFetchIt()
    {
        $this->formItWithAjax(str_repeat('ab', 16));
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);
        $fetchit->process('abc', []);

        // [[!FormIt]] of its own further down the page.
        $this->modx->regClientScript('/assets/components/formit/js/web/formit.js');

        $this->assertSame(['<script src="/assets/components/formit/js/web/formit.js"></script>'], $this->modx->jscripts);
    }

    // ------------------------------------------------------- full-page cache

    const ACTION = '0123456789abcdef0123456789abcdef';

    /**
     * session_id() cannot change once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testWithThePageCacheAnotherSessionFindsTheForm()
    {
        // The visitor who rendered the page keeps the properties in the
        // session; one served the cached HTML has none of them.
        $this->modx->options['fetchit.page_cache'] = true;
        $this->withSession();
        $this->fetchit()->storeActionProperties(self::ACTION, ['snippet' => 'FormIt', 'pdo' => new stdClass()]);

        $_SESSION = [];

        $this->assertSame(['snippet' => 'FormIt'], $this->fetchit()->loadActionProperties(self::ACTION));
        $this->modx->removeCache();
    }

    /**
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testWithoutThePageCacheNothingIsKeptBeyondTheSession()
    {
        $this->withSession();
        $this->fetchit()->storeActionProperties(self::ACTION, ['snippet' => 'FormIt']);

        $_SESSION = [];

        $this->assertNull($this->fetchit()->loadActionProperties(self::ACTION));
        $this->assertDirectoryDoesNotExist($this->modx->getCachePath() . 'fetchit/forms');
        $this->modx->removeCache();
    }

    public function testAKeyThatIsNotAnActionNeverReachesTheStore()
    {
        // X-FetchIt-Action comes from the client.
        $this->modx->options['fetchit.page_cache'] = true;
        file_put_contents($this->modx->getCachePath() . 'secret.php', "<?php exit; ?>\n{\"snippet\":\"Evil\"}");

        foreach (['../secret', '../../cache/secret', str_repeat('g', 32), strtoupper(self::ACTION)] as $action) {
            $this->assertNull($this->fetchit()->loadActionProperties($action), $action);
        }
        $this->fetchit()->storeActionProperties('../evil', ['snippet' => 'FormIt']);
        $this->assertFileDoesNotExist($this->modx->getCachePath() . 'fetchit/evil.php');
        $this->modx->removeCache();
    }

    private function storedForm($content)
    {
        $dir = $this->modx->getCachePath() . 'fetchit/forms/01/';
        mkdir($dir, 0775, true);
        file_put_contents($dir . self::ACTION . '.php', $content);
    }

    private function loggedText()
    {
        return implode("\n", array_column($this->modx->logged, 1));
    }

    public function testWithThePageCacheAFailingStoreIsNotAMissingForm()
    {
        // The visitor is told to try later, not that the form is gone.
        $this->modx->options['fetchit.page_cache'] = true;
        $this->storedForm('not a form file');

        $response = $this->decode($this->fetchit()->process(self::ACTION));

        $this->assertFalse($response['success']);
        $this->assertSame('fetchit_err_store', $response['message']);
        $this->assertStringContainsString('cannot be read', $this->loggedText());
        $this->modx->removeCache();
    }

    public function testASubmissionAnsweredWithAStoreFailureIsProcessedByItsRetry()
    {
        // Nothing was processed: the retry must not get the failure kept for an hour.
        $this->modx->options['fetchit.page_cache'] = true;
        $snippet = $this->counted();
        $this->storedForm('not a form file');
        $first = $this->fetchit()->submit(self::ACTION, ['email' => 'a@b.c'], self::UUID, function () {});
        file_put_contents($this->modx->getCachePath() . 'fetchit/forms/01/' . self::ACTION . '.php', FetchItFileStore::HIDE . '{"snippet":"Handler"}');

        $retry = $this->fetchit()->submit(self::ACTION, ['email' => 'a@b.c'], self::UUID, function () {});

        $this->assertSame('fetchit_err_store', $this->decode($first['body'])['message']);
        $this->assertSame('Run 1', $this->decode($retry['body'])['message']);
        $this->assertSame(1, $snippet->runs);
        $this->modx->removeCache();
    }

    public function testWithThePageCacheStoredPropertiesThatAreNotJsonAreLogged()
    {
        $this->modx->options['fetchit.page_cache'] = true;
        $this->storedForm("<?php exit; ?>\n{\"snippet\":");
        $fetchit = $this->fetchit();

        $response = $this->decode($fetchit->process(self::ACTION));
        $fetchit->loadActionProperties(self::ACTION);

        $this->assertSame('fetchit_err_action_nf', $response['message']);
        $logged = array_values(array_filter(array_column($this->modx->logged, 1), function ($message) {
            return strpos($message, 'not valid JSON') !== false;
        }));
        $this->assertCount(1, $logged, 'Logged once');
        $this->assertStringContainsString('[FetchIt] The stored properties of form 01234567 are not valid JSON (Syntax error)', $logged[0]);
        $this->modx->removeCache();
    }

    public function testWithThePageCacheAFormThatCannotBeStoredIsLogged()
    {
        $this->modx->options['fetchit.page_cache'] = true;
        file_put_contents($this->modx->getCachePath() . 'fetchit', 'a file where the directory should be');

        $this->fetchit()->storeActionProperties(self::ACTION, ['snippet' => 'FormIt']);

        $this->assertStringContainsString('[FetchIt] The properties of form 01234567 could not be stored;'
            . ' it does not work from a full-page cache', $this->loggedText());
        $this->modx->removeCache();
    }

    public function testTheConfigAsksForAFreshTokenOnlyWithThePageCacheAndTheProtection()
    {
        $this->assertArrayNotHasKey('freshToken', $this->fetchit()->clientConfig('abc'));

        $this->modx->options['fetchit.page_cache'] = true;
        $this->assertArrayNotHasKey('freshToken', $this->fetchit()->clientConfig('abc'), 'Protection is off here');

        $this->modx->options['fetchit.protection'] = true;
        $this->assertTrue($this->fetchit()->clientConfig('abc')['freshToken']);
    }

    // ----------------------------------------------------------------- redirect

    private function handler($answer = '{"success":true,"message":"Sent","data":[]}')
    {
        return $this->addSnippet('Handler', function () use ($answer) {
            return $answer;
        });
    }

    public function testRedirectToOfTheCallGoesIntoASuccess()
    {
        $this->modx->urls[5] = 'https://example.com/thanks/';
        $this->handler();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler', 'redirectTo' => '5', 'redirectParams' => '{"from":"form"}']);

        $body = $fetchit->withRedirect('abc', '{"success":true,"message":"Sent","data":[]}');

        $this->assertSame(['success' => true, 'message' => 'Sent', 'data' => [], 'redirect' => 'https://example.com/thanks/?from=form'], $this->decode($body));
        $this->assertSame([5, '', ['from' => 'form'], 'full'], $this->modx->madeUrls[0]);
    }

    public function testRedirectToIsNotAddedToAnError()
    {
        $this->modx->urls[5] = 'https://example.com/thanks/';
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler', 'redirectTo' => '5']);
        $error = '{"success":false,"message":"Check the form","data":{"email":"Required"}}';

        $this->assertSame($error, $fetchit->withRedirect('abc', $error));
    }

    public function testWithoutRedirectToTheAnswerIsLeftAsItIs()
    {
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);
        $body = '{"success":true,"message":"Sent é","data":[]}';

        $this->assertSame($body, $fetchit->withRedirect('abc', $body));
    }

    public function testRedirectToIsLeftToFormIt()
    {
        $this->modx->urls[5] = 'https://example.com/thanks/';
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'formit@contact', 'redirectTo' => '5']);
        $body = '{"success":true,"message":"Sent","data":[]}';

        $this->assertSame($body, $fetchit->withRedirect('abc', $body));
        $this->assertSame([], $this->modx->madeUrls);
    }

    public function testRedirectToAsAPathOrAUrl()
    {
        $this->modx->options['site_url'] = 'https://site.test/';
        $fetchit = $this->fetchit();

        $this->assertSame('https://site.test/thanks/?a=b', $fetchit->redirectUrl(['redirectTo' => '/thanks/', 'redirectParams' => '{"a":"b"}']));
        $this->assertSame('https://site.test/thanks/', $fetchit->redirectUrl(['redirectTo' => 'thanks/']));
        $this->assertSame('https://example.com/x?y=1&a=b', $fetchit->redirectUrl(['redirectTo' => 'https://example.com/x?y=1', 'redirectParams' => ['a' => 'b']]));
        $this->assertSame('', $fetchit->redirectUrl(['redirectTo' => '  ']));
        $this->assertSame('', $fetchit->redirectUrl([]));
    }

    public function testRedirectToAMissingResourceIsLogged()
    {
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler', 'redirectTo' => '404']);
        $body = '{"success":true,"message":"Sent","data":[]}';

        $this->assertSame($body, $fetchit->withRedirect('abc', $body));
        $this->assertStringContainsString('redirectTo', $this->modx->logged[0][1]);
    }

    public function testRedirectParamsThatAreNotAnObjectAreLogged()
    {
        $this->modx->urls[5] = 'https://example.com/thanks/';

        $this->assertSame('https://example.com/thanks/', $this->fetchit()->redirectUrl(['redirectTo' => '5', 'redirectParams' => '{oops']));
        $this->assertStringContainsString('redirectParams', $this->modx->logged[0][1]);
    }

    public function testACaughtRedirectOfFormItIsASuccessWithItsMessage()
    {
        $this->formit();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt', 'successMessage' => 'Sent', 'hooks' => 'redirect']);

        $body = $fetchit->redirectAnswer('abc', 'https://example.com/thanks/', ['email' => 'a@b.c']);

        $this->assertSame(['success' => true, 'message' => 'Sent', 'data' => [], 'redirect' => 'https://example.com/thanks/'], $this->decode($body));
    }

    public function testACaughtRedirectOfAnotherSnippetIsASuccess()
    {
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $body = $fetchit->redirectAnswer('abc', '/thanks/', []);

        $this->assertSame(['success' => true, 'message' => 'fetchit_success_submit', 'data' => [], 'redirect' => '/thanks/'], $this->decode($body));
    }

    // ------------------------------------------------------ the request input

    const KEY = '0123456789abcdef0123456789abcdef';

    private function refuse(array $server, array $post = [], array $files = [], $postMaxSize = '8M')
    {
        $refused = $this->fetchit()->refuseRequest($server, $post, $files, $postMaxSize);

        return $refused === null ? null : [$refused['status'], $this->decode($refused['body'])['message']];
    }

    public function testASubmissionWithAKeyOfAFormGoesOn()
    {
        $this->assertNull($this->refuse(['HTTP_X_FETCHIT_ACTION' => self::KEY, 'CONTENT_LENGTH' => '10'], ['a' => '1']));
    }

    public function testASubmissionWithoutAKeyIsRefused()
    {
        $this->assertSame([200, 'fetchit_err_action_ns'], $this->refuse(['CONTENT_LENGTH' => '10'], ['a' => '1']));
    }

    /**
     * @dataProvider malformedKeys
     */
    public function testAMalformedKeyIsRefused($key)
    {
        $this->assertSame([200, 'fetchit_err_action_nf'], $this->refuse(['HTTP_X_FETCHIT_ACTION' => $key], ['a' => '1']));
        $this->assertSame([200, 'fetchit_err_action_nf'], $this->refuse(['HTTP_X_FETCHIT_ACTION' => $key, 'CONTENT_LENGTH' => '10485760']));
    }

    public function malformedKeys()
    {
        return [['abc'], ['0'], ['../../config'], [strtoupper(self::KEY)], [self::KEY . '0']];
    }

    /**
     * @dataProvider postMaxSizes
     */
    public function testABodyOverPostMaxSizeSaysSo($postMaxSize, $bytes)
    {
        // PHP leaves $_POST and $_FILES empty then.
        $server = ['HTTP_X_FETCHIT_ACTION' => self::KEY, 'CONTENT_LENGTH' => (string)($bytes + 1)];
        $this->assertSame([413, 'fetchit_err_too_large'], $this->refuse($server, [], [], $postMaxSize));

        // Within the limit: a body PHP does not read into $_POST, as JSON.
        $server['CONTENT_LENGTH'] = (string)$bytes;
        $this->assertNull($this->refuse($server, [], [], $postMaxSize));
    }

    public function postMaxSizes()
    {
        return [['1000', 1000], ['64K', 65536], ['8M', 8388608], ['8M ', 8388608], ['1g', 1073741824]];
    }

    public function testNoPostMaxSizeIsNoLimit()
    {
        $this->assertNull($this->refuse(['HTTP_X_FETCHIT_ACTION' => self::KEY, 'CONTENT_LENGTH' => '10485760'], [], [], '0'));
    }

    public function testARequestWithoutFieldsIsLeftToTheRedirect()
    {
        $this->assertNull($this->refuse([]));
        $this->assertNull($this->refuse(['HTTP_X_FETCHIT_ACTION' => self::KEY]));
        $this->assertNull($this->refuse(['HTTP_X_FETCHIT_ACTION' => self::KEY, 'CONTENT_LENGTH' => '0']));
        $this->assertNull($this->refuse(['CONTENT_LENGTH' => '10485760']));
        // Files arrived, so the body was not too large.
        $this->assertNull($this->refuse(['HTTP_X_FETCHIT_ACTION' => self::KEY, 'CONTENT_LENGTH' => '10485760'], [], ['f' => ['name' => 'a']]));
    }

    private function openPage(array $fields = [], array $policies = [])
    {
        $resource = $this->modx->resources[7] = new FakeResource(7, $fields);
        $resource->modx = $this->modx;
        $resource->policies = $policies;
        FetchIt::openPage($this->modx, 7);

        return $this->modx->resource === $resource;
    }

    public function testThePageOfTheFormBecomesTheResourceInItsContext()
    {
        $this->assertTrue($this->openPage(['context_key' => 'shop']));
        $this->assertSame('shop', $this->modx->context->key);
    }

    /**
     * @dataProvider closedPages
     */
    public function testAPageTheVisitorMayNotOpenIsNotUsed(array $fields, array $policies = [])
    {
        foreach (['web', 'shop'] as $context) {
            // Closed in its own context only.
            $this->assertFalse($this->openPage($fields + ['context_key' => $context], [$context => $policies ?: ['load', 'view']]));
            $this->assertNull($this->modx->resource);
            $this->assertSame('web', $this->modx->context->key);
        }
    }

    public function closedPages()
    {
        return [
            'unpublished' => [['published' => 0]],
            'deleted' => [['deleted' => 1]],
            'no view policy' => [[], ['load']],
            'no load policy' => [[], ['view']],
        ];
    }

    public function testAPageOpenOnlyInItsContextIsUsed()
    {
        // The visitor is logged in to the context of the page, not to web.
        $this->assertTrue($this->openPage(['context_key' => 'shop'], ['web' => []]));
        $this->assertSame('shop', $this->modx->context->key);
    }

    public function testAContextThatCannotBePreparedIsNotUsed()
    {
        $this->modx->brokenContexts = ['shop'];

        $this->assertFalse($this->openPage(['context_key' => 'shop']));
        $this->assertSame('web', $this->modx->context->key);
    }

    public function testAMissingPageAndAClosedContextAreNotUsed()
    {
        FetchIt::openPage($this->modx, 99);
        $this->assertNull($this->modx->resource);

        $this->modx->closedContexts = ['shop'];
        $this->assertFalse($this->openPage(['context_key' => 'shop']));
        $this->assertSame('web', $this->modx->context->key);
    }

    public function testAManagerSendsAFormOfAnUnpublishedPage()
    {
        // The permission of the context of the page counts.
        $this->modx->permissions = ['shop' => ['view_unpublished']];

        $this->assertFalse($this->openPage(['published' => 0]));
        $this->assertTrue($this->openPage(['published' => 0, 'context_key' => 'shop']));
    }

    public function testAnUnpublishedPageIsClosedWithoutASession()
    {
        // hasPermission() of MODX allows everything then.
        $this->modx->sessionState = modX::SESSION_STATE_UNINITIALIZED;

        $this->assertFalse($this->openPage(['published' => 0]));
        $this->assertTrue($this->openPage());
    }

    public function testTheSnippetRunsItsOwnFormWhateverTheHeader()
    {
        $own = $this->addSnippet('Own', function () {
            return '';
        });
        $other = $this->addSnippet('Other', function () {
            return '';
        });
        $this->fetchit()->storeActionProperties(self::KEY, ['snippet' => 'Other']);
        $_SERVER['HTTP_X_FETCHIT_ACTION'] = self::KEY;
        $modx = $this->modx;
        $scriptProperties = ['snippet' => 'Own', 'form' => 'form'];

        try {
            $html = include MODX_CORE_PATH . 'components/fetchit/elements/snippets/fetchit.php';
        } finally {
            unset($_SERVER['HTTP_X_FETCHIT_ACTION']);
        }

        $this->assertStringContainsString('data-fetchit="' . md5(http_build_query($scriptProperties)) . '"', $html);
        $this->assertNotNull($own->received);
        $this->assertNull($other->received);
    }

    // ------------------------------------------------------------- submissions

    const UUID = '0f8fad5b-d9cb-469f-a165-70867728950e';

    /** @var string[] */
    private $headers = [];

    private function counted()
    {
        $runs = 0;
        $snippet = $this->addSnippet('Handler', function () use (&$runs) {
            $runs++;

            return json_encode(['success' => true, 'message' => 'Run ' . $runs, 'data' => []]);
        });
        $snippet->runs = &$runs;

        return $snippet;
    }

    private function send(FetchIt $fetchit, $submission = '', array $post = ['email' => 'a@b.c'])
    {
        $this->headers = [];

        return $fetchit->submit('abc', $post, $submission, function ($line) {
            $this->headers[] = $line;
        });
    }

    public function testSubmitProcessesTheForm()
    {
        $snippet = $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $answer = $this->send($fetchit);

        $this->assertSame(200, $answer['status']);
        $this->assertSame('Run 1', $this->decode($answer['body'])['message']);
        $this->assertSame(['email' => 'a@b.c'], $snippet->received['fields']);
        $this->assertSame([], $this->headers);
    }

    public function testARetryOfASubmissionGetsTheKeptAnswer()
    {
        $snippet = $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $first = $this->send($fetchit, self::UUID);
        $retry = $this->send($this->fetchit(), self::UUID);

        $this->assertSame(1, $snippet->runs);
        $this->assertSame($first, $retry);
        $this->assertSame('Run 2', $this->decode($this->send($fetchit, '1b4e28ba-2fa1-41d2-883f-0016d3cca427')['body'])['message']);
    }

    public function testWithoutAKeyNothingIsKept()
    {
        $snippet = $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $this->send($fetchit);
        $this->send($fetchit, 'not-a-uuid');

        $this->assertSame(2, $snippet->runs);
        $this->assertDirectoryDoesNotExist($this->modx->getCachePath() . 'fetchit/answers');
    }

    public function testASubmissionStillProcessedIsPending()
    {
        $snippet = $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);
        $fetchit->guard()->claim($fetchit->guard()->submissionKey('abc', self::UUID));

        $answer = $this->send($fetchit, self::UUID);

        $this->assertSame(0, $snippet->runs);
        $this->assertSame(409, $answer['status']);
        $this->assertSame(['X-FetchIt-Refused: pending'], $this->headers);
        $this->assertSame(['success' => false, 'message' => 'fetchit_err_pending', 'data' => []], $this->decode($answer['body']));
    }

    public function testARefusedSubmissionDoesNotTakeTheKey()
    {
        $snippet = $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function () {
            $this->modx->event->output('Blocked');
        };

        $refused = $this->send($fetchit, self::UUID);
        $this->modx->plugins = [];
        $retry = $this->send($fetchit, self::UUID);

        $this->assertSame('Blocked', $this->decode($refused['body'])['message']);
        $this->assertSame('Run 1', $this->decode($retry['body'])['message']);
        $this->assertSame(1, $snippet->runs);
    }

    public function testTheKeptAnswerHasTheRedirect()
    {
        $this->modx->urls[5] = 'https://example.com/thanks/';
        $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler', 'redirectTo' => '5']);

        $first = $this->send($fetchit, self::UUID);
        $retry = $this->send($fetchit, self::UUID);

        $this->assertSame('https://example.com/thanks/', $this->decode($first['body'])['redirect']);
        $this->assertSame($first['body'], $retry['body']);
    }

    public function testAnArrayAnswerIsSentAsJson()
    {
        $this->addSnippet('Handler', function () {
            return ['success' => true, 'message' => 'Sent', 'data' => []];
        });
        $fetchit = $this->fetchit(['json_response' => false]);
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $this->assertSame('{"success":true,"message":"Sent","data":[]}', $this->send($fetchit)['body']);
    }

    public function testClientConfigHasNoTimeoutAndNoRetriesByDefault()
    {
        $config = $this->fetchit()->clientConfig('abc');

        $this->assertSame(0, $config['timeout']);
        $this->assertSame(0, $config['retries']);
        $this->assertSame('fetchit_err_timeout', $config['timeoutMessage']);
    }

    public function testClientConfigTakesTheTimeoutAndTheRetriesOfTheCall()
    {
        $config = $this->fetchit(['timeout' => '15', 'retries' => '2'])->clientConfig('abc');

        $this->assertSame(15, $config['timeout']);
        $this->assertSame(2, $config['retries']);
    }

    public function testClientConfigKeepsTheTimeoutAndTheRetriesInBounds()
    {
        $config = $this->fetchit(['timeout' => '-5', 'retries' => '50'])->clientConfig('abc');
        $this->assertSame(0, $config['timeout']);
        $this->assertSame(5, $config['retries']);

        $config = $this->fetchit(['timeout' => 'x', 'retries' => '-1'])->clientConfig('abc');
        $this->assertSame(0, $config['timeout']);
        $this->assertSame(0, $config['retries']);
    }

    public function testClientConfigHasTheLimitsOfPhpInBytes()
    {
        // Neither can be changed at run time, so PHP is started with them.
        $limits = function ($postMaxSize, $uploadMaxFilesize) {
            $code = 'require ' . var_export(__DIR__ . '/bootstrap.php', true) . ';'
                . '$modx = new modX(); $fetchit = new FetchIt($modx);'
                . '$config = $fetchit->clientConfig("abc");'
                . 'echo json_encode([$config["maxSize"], $config["maxFileSize"], $config["tooLargeMessage"]]);';

            return json_decode(shell_exec(escapeshellarg(PHP_BINARY) . " -d post_max_size={$postMaxSize}"
                . " -d upload_max_filesize={$uploadMaxFilesize} -r " . escapeshellarg($code)), true);
        };

        $this->assertSame([8388608, 65536, 'fetchit_err_too_large'], $limits('8M', '64K'));
        $this->assertSame([0, 0, 'fetchit_err_too_large'], $limits('0', '-1'));
    }

    public function testRedirectToStaysOnTheServer()
    {
        $config = $this->fetchit(['redirectTo' => '5', 'redirectParams' => '{"a":"b"}'])->clientConfig('abc');

        $this->assertArrayNotHasKey('redirectTo', $config);
        $this->assertArrayNotHasKey('redirectParams', $config);
    }

    // --------------------------------------------------- OnFetchItAfterProcess

    /** @return array[] The params of every OnFetchItAfterProcess */
    private function afterEvents()
    {
        $events = [];
        foreach ($this->modx->invoked as list($event, $params)) {
            if ($event === 'OnFetchItAfterProcess') {
                $events[] = $params;
            }
        }

        return $events;
    }

    public function testPluginsGetTheResultOfTheProcessingOncePerSubmission()
    {
        $this->modx->urls[5] = 'https://example.com/thanks/';
        $this->counted();
        $fetchit = $this->fetchit();
        $properties = ['snippet' => 'Handler', 'redirectTo' => '5'];
        $fetchit->storeActionProperties('abc', $properties);

        $answer = $this->send($fetchit, self::UUID);
        $this->send($fetchit, self::UUID);

        $this->assertSame([[
            'action' => 'abc',
            'fields' => ['email' => 'a@b.c'],
            'properties' => $properties,
            'response' => $this->decode($answer['body']),
            'FetchIt' => $fetchit,
        ]], $this->afterEvents());
        $this->assertSame('https://example.com/thanks/', $this->afterEvents()[0]['response']['redirect']);
    }

    public function testPluginsGetTheErrorsOfTheFields()
    {
        $this->addSnippet('FormIt', function () {
            $this->modx->setPlaceholder('fi.error.email', 'Wrong address');

            return '';
        });
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt']);

        $this->send($fetchit);

        $response = $this->afterEvents()[0]['response'];
        $this->assertFalse($response['success']);
        $this->assertSame(['email' => 'Wrong address'], $response['data']);
    }

    public function testPluginsAreNotToldOfWhatWasNotProcessed()
    {
        $this->counted();
        $fetchit = $this->fetchit();
        $this->send($fetchit);
        $this->assertSame([], $this->afterEvents(), 'No such form');

        $fetchit->storeActionProperties('abc', ['snippet' => 'Missing']);
        $this->send($fetchit);
        $this->assertSame([], $this->afterEvents(), 'No such snippet');

        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);
        $this->modx->plugins['OnFetchItBeforeProcess'][] = function () {
            $this->modx->event->output('Blocked');
        };
        $this->send($fetchit);
        $this->postPage($fetchit);
        $this->assertSame([], $this->afterEvents(), 'Refused');
    }

    public function testPluginsAreNotToldOfAFormFormItPassedOver()
    {
        $this->formit();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'FormIt', 'submitVar' => 'send']);

        $this->send($fetchit);
        $this->assertSame([], $this->afterEvents());

        $this->send($fetchit, '', ['email' => 'a@b.c', 'send_next' => '1']);
        $this->assertCount(1, $this->afterEvents());
    }

    public function testPluginsDoNotGetTheFilesInTheFields()
    {
        $_FILES = ['cv' => ['name' => 'cv.pdf', 'tmp_name' => '/tmp/x']];
        $snippet = $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        try {
            $this->send($fetchit);
        } finally {
            $_FILES = [];
        }

        $this->assertArrayHasKey('cv', $snippet->received['fields']);
        $this->assertSame(['email' => 'a@b.c'], $this->afterEvents()[0]['fields']);
    }

    public function testTheAnswerIsKeptBeforeThePluginsRun()
    {
        $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);
        $status = null;
        $this->modx->plugins['OnFetchItAfterProcess'][] = function () use (&$status) {
            $status = $this->send($this->fetchit(), self::UUID)['status'];
        };

        $this->send($fetchit, self::UUID);

        $this->assertSame(200, $status);
    }

    public function testACaughtRedirectIsAnsweredBeforeThePluginsRun()
    {
        $fetchit = $this->catching();
        $this->redirecting($fetchit);
        $seen = [];
        $this->modx->plugins['OnFetchItAfterProcess'][] = function () use ($fetchit, &$seen) {
            $seen = [count($fetchit->responses), $this->send($this->fetchit(), self::UUID)['status']];
        };

        $this->sendAndExit($fetchit, self::UUID);

        $this->assertSame([1, 200], $seen);
    }

    public function testAnObjectFromTheSnippetDoesNotBreakThePage()
    {
        $this->addSnippet('Handler', function () {
            return new stdClass();
        });

        $this->postPage($this->catching());

        $this->assertCount(1, $this->afterEvents());
        $this->assertNull($this->afterEvents()[0]['response']);
    }

    public function testPluginsAreNotToldOfAPageWhoseProcessingFailed()
    {
        $fetchit = $this->catching();
        $this->addSnippet('Handler', function () {
            throw new RuntimeException('Broken');
        });
        try {
            $this->postPage($fetchit);
            $this->fail('The error was lost');
        } catch (RuntimeException $e) {
            $this->assertSame('Broken', $e->getMessage());
        }
        // An error handler of the site redirects.
        $fetchit->sentHeaders[] = 'Location: https://example.com/error/';

        $fetchit->finishRedirect();

        $this->assertSame([], $this->afterEvents());
    }

    public function testARedirectOfTheSecondFormIsNotLost()
    {
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/two-redirects.php');

        $this->assertSame('First Second', trim((string)shell_exec($command)));
    }

    /**
     * session_id() cannot change once PHPUnit has printed anything.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     */
    public function testPluginsAreToldWhenTheProcessingEndsTheSession()
    {
        $this->withSession();
        $this->addSnippet('Handler', function () {
            $_SESSION = [];

            return json_encode(['success' => true, 'message' => 'Bye', 'data' => []]);
        });
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $this->send($fetchit);

        $this->assertSame(['snippet' => 'Handler'], $this->afterEvents()[0]['properties']);
    }

    public function testAPluginAfterTheProcessingDoesNotChangeTheAnswer()
    {
        $this->counted();
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);
        $this->modx->plugins['OnFetchItAfterProcess'][] = function () {
            $this->modx->event->output('Changed');
            echo 'debug';
            throw new Error('CRM down');
        };
        $level = ob_get_level();

        $answer = $this->send($fetchit, self::UUID);

        $this->assertSame($level, ob_get_level(), 'The output of the plugin would come before the answer');

        $this->assertSame('Run 1', $this->decode($answer['body'])['message']);
        $this->assertSame($answer, $this->send($fetchit, self::UUID));
        $this->assertCount(1, $this->modx->logged);
        $this->assertStringContainsString('"Test"', $this->modx->logged[0][1]);
        $this->assertStringContainsString('CRM down (' . __FILE__, $this->modx->logged[0][1]);
    }

    public function testPluginsAreToldOfACaughtRedirect()
    {
        $fetchit = $this->catching();
        $this->redirecting($fetchit);

        $this->sendAndExit($fetchit, self::UUID);

        $this->assertCount(1, $this->afterEvents());
        $this->assertSame($this->decode($fetchit->responses[0]), $this->afterEvents()[0]['response']);
        $this->assertSame(['email' => 'a@b.c'], $this->afterEvents()[0]['fields']);
    }

    /** Post the page itself, as a form without JavaScript does. */
    private function postPage(FetchIt $fetchit)
    {
        $handled = new ReflectionProperty(FetchIt::class, 'handled');
        if (PHP_VERSION_ID < 80100) {
            $handled->setAccessible(true);
        }
        $handled->setValue(null, []);
        $_POST = ['email' => 'a@b.c'];
        try {
            $fetchit->processPage('abc', []);
        } finally {
            $_POST = [];
            $handled->setValue(null, []);
        }
    }

    public function testPluginsAreToldOfAFormSentWithoutJavaScript()
    {
        $this->counted();
        $fetchit = $this->catching();

        $fetchit->processPage('abc', []);
        $this->assertSame([], $this->afterEvents(), 'The page was only shown');

        $this->postPage($fetchit);
        $fetchit->finishRedirect();

        $this->assertCount(1, $this->afterEvents());
        $this->assertSame('Run 2', $this->afterEvents()[0]['response']['message']);
        $this->assertSame(['email' => 'a@b.c'], $this->afterEvents()[0]['fields']);
    }

    public function testPluginsAreToldOfARedirectWithoutJavaScriptWhichGoesOn()
    {
        $fetchit = $this->catching();
        $fetchit->headersSent = true;
        $this->redirecting($fetchit);

        try {
            $this->postPage($fetchit);
            $this->fail('The processing did not end the request');
        } catch (FetchItTestExit $exit) {
            $this->assertSame([], $fetchit->responses);
        }

        $this->assertCount(1, $this->afterEvents());
        $this->assertTrue($this->afterEvents()[0]['response']['success']);
        $this->assertSame('https://example.com/thanks/', $this->afterEvents()[0]['response']['redirect']);
        $this->assertSame([], $this->modx->logged);
    }

    public function testAnAnswerThatIsNotJsonGivesPluginsNull()
    {
        $this->addSnippet('Handler', function () {
            return 'Sent';
        });
        $fetchit = $this->fetchit();
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $this->send($fetchit);

        $this->assertNull($this->afterEvents()[0]['response']);
    }

    // ------------------------------------------------------ a caught redirect

    /**
     * A FetchIt whose response headers are given, and whose response is
     * recorded instead of sent: PHPUnit's own output buffer must stay.
     */
    private function catching()
    {
        $fetchit = new CatchingFetchIt($this->modx);
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        return $fetchit;
    }

    /**
     * A processing snippet that sends a redirect as $modx->sendRedirect()
     * does: a Location header, then exit, which runs finishRedirect() at
     * the shutdown. FetchItTestExit stands for exit; a null location is a
     * processing that ends with no answer.
     */
    private function redirecting(CatchingFetchIt $fetchit, $location = 'https://example.com/thanks/')
    {
        $this->addSnippet('Handler', function () use ($fetchit, $location) {
            if ($location !== null) {
                $fetchit->sentHeaders[] = 'Location: ' . $location;
            }
            $fetchit->finishRedirect();

            throw new FetchItTestExit();
        });
    }

    private function sendAndExit(FetchIt $fetchit, $submission = '')
    {
        try {
            $this->send($fetchit, $submission);
        } catch (FetchItTestExit $exit) {
            return;
        }
        $this->fail('The processing did not end the request');
    }

    public function testACaughtRedirectIsAnsweredAndKeptForTheRetries()
    {
        $fetchit = $this->catching();
        $this->redirecting($fetchit);

        $this->sendAndExit($fetchit, self::UUID);
        $retry = $this->send($this->fetchit(), self::UUID);

        $this->assertCount(1, $fetchit->responses);
        $this->assertSame(['success' => true, 'message' => 'fetchit_success_submit', 'data' => [], 'redirect' => 'https://example.com/thanks/'], $this->decode($fetchit->responses[0]));
        $this->assertSame($fetchit->responses[0], $retry['body']);
        $this->assertSame([], $this->modx->logged);
    }

    public function testACaughtRedirectIsAnsweredEvenWhenItsAnswerCannotBeBuilt()
    {
        $fetchit = $this->catching();
        $fetchit->failAnswer = true;
        $this->redirecting($fetchit);

        $this->sendAndExit($fetchit, self::UUID);
        $retry = $this->send($this->fetchit(), self::UUID);

        $this->assertCount(1, $fetchit->responses);
        $this->assertSame(['success' => true, 'message' => '', 'data' => [], 'redirect' => 'https://example.com/thanks/'], $this->decode($fetchit->responses[0]));
        $this->assertSame($fetchit->responses[0], $retry['body']);
        $this->assertCount(1, $this->modx->logged);
        $this->assertStringContainsString('form abc', $this->modx->logged[0][1]);
        $this->assertStringContainsString('https://example.com/thanks/', $this->modx->logged[0][1]);
        $this->assertStringContainsString('No answer here', $this->modx->logged[0][1]);
    }

    public function testAProcessingThatEndsWithoutAnAnswerIsLoggedWhenItsAnswerIsKept()
    {
        $fetchit = $this->catching();
        $this->redirecting($fetchit, null);

        $this->sendAndExit($fetchit, self::UUID);

        $this->assertSame([], $fetchit->responses);
        $this->assertCount(1, $this->modx->logged);
        $this->assertStringContainsString('form abc ended without an answer', $this->modx->logged[0][1]);
        $this->assertSame(409, $this->send($this->fetchit(), self::UUID)['status']);
        $this->assertSame([], $this->afterEvents());
    }

    public function testAProcessingThatEndsWithoutAnAnswerIsNotLoggedWhenNothingIsKept()
    {
        $fetchit = $this->catching();
        $this->redirecting($fetchit, null);

        $this->sendAndExit($fetchit);

        $this->assertSame([], $fetchit->responses);
        $this->assertSame([], $this->modx->logged);
    }

    public function testARedirectAfterTheOutputBeganIsLogged()
    {
        $fetchit = $this->catching();
        $fetchit->headersSent = true;
        $this->redirecting($fetchit);

        $this->sendAndExit($fetchit, self::UUID);

        $this->assertSame([], $fetchit->responses);
        $this->assertCount(1, $this->modx->logged);
        $this->assertStringContainsString('https://example.com/thanks/', $this->modx->logged[0][1]);
        $this->assertStringContainsString('echo or a BOM', $this->modx->logged[0][1]);
    }

    public function testNothingIsCaughtOutsideTheProcessing()
    {
        $fetchit = $this->catching();
        $fetchit->sentHeaders[] = 'Location: https://example.com/thanks/';
        $this->counted();

        $this->send($fetchit, self::UUID);
        $fetchit->finishRedirect();

        $this->assertSame([], $fetchit->responses);
        $this->assertSame([], $this->modx->logged);
    }

    public function testAnErrorOfTheProcessingEndsTheCatching()
    {
        $fetchit = $this->catching();
        $this->addSnippet('Handler', function () {
            throw new RuntimeException('Broken');
        });
        try {
            $this->send($fetchit, self::UUID);
            $this->fail('The error was lost');
        } catch (RuntimeException $e) {
            $this->assertSame('Broken', $e->getMessage());
        }
        $fetchit->sentHeaders[] = 'Location: https://example.com/thanks/';

        $fetchit->finishRedirect();

        $this->assertSame([], $fetchit->responses);
    }

    public function testAFailedProcessingWithAKeptAnswerIsLoggedAndGoesOnUp()
    {
        $fetchit = $this->catching();
        $this->addSnippet('Handler', function () {
            throw new RuntimeException('Mail server down');
        });
        try {
            $this->send($fetchit, self::UUID);
            $this->fail('The error was lost');
        } catch (RuntimeException $e) {
            $this->assertSame('Mail server down', $e->getMessage());
        }
        $this->assertSame([], $this->afterEvents());
        $retry = $this->send($this->fetchit(), self::UUID);

        $this->assertCount(1, $this->modx->logged);
        $this->assertStringContainsString('form abc failed: Mail server down', $this->modx->logged[0][1]);
        $this->assertStringContainsString('still processed for an hour', $this->modx->logged[0][1]);
        $this->assertSame(409, $retry['status'], 'The snippet may have done part of its work');
    }

    public function testARedirectAfterTheOutputBeganLeavesTheRetriesPending()
    {
        $fetchit = $this->catching();
        $fetchit->headersSent = true;
        $this->redirecting($fetchit);

        $this->sendAndExit($fetchit, self::UUID);

        $this->assertStringContainsString('still processed for an hour', $this->modx->logged[0][1]);
    }

    public function testAProcessingThatReadsAnotherFormFromAFailingStoreKeepsItsAnswer()
    {
        // The store failed for the other form only: this one was processed.
        $this->modx->options['fetchit.page_cache'] = true;
        $this->storedForm('not a form file');
        $runs = 0;
        $fetchit = $this->fetchit();
        $this->addSnippet('Handler', function () use (&$runs, $fetchit) {
            $runs++;
            $fetchit->loadActionProperties(self::ACTION);

            return '{"success":true,"message":"Sent","data":[]}';
        });
        $fetchit->storeActionProperties('abc', ['snippet' => 'Handler']);

        $first = $this->send($fetchit, self::UUID);
        $retry = $this->send($this->fetchit(), self::UUID);

        $this->assertSame(1, $runs);
        $this->assertSame($first['body'], $retry['body']);
        $this->modx->removeCache();
    }

    public function testTheSnippetDoesNotDeclarePropertiesOfTheProcessingSnippet()
    {
        $snippets = require dirname(MODX_CORE_PATH) . '/_build/elements/snippets.php';

        // Their defaults would be stored with the form and override the values of the processing snippet.
        foreach (['redirectTo', 'redirectParams', 'timeout', 'retries'] as $name) {
            $this->assertArrayNotHasKey($name, $snippets['FetchIt']['properties']);
        }
    }
}

/**
 * As exit in a processing snippet.
 */
class FetchItTestExit extends Exception
{
}

/**
 * FetchIt with the response headers of a test and its response recorded.
 */
class CatchingFetchIt extends FetchIt
{
    /** @var string[] As headers_list() */
    public $sentHeaders = [];

    /** @var bool As headers_sent() */
    public $headersSent = false;

    /** @var string[] What respond() was given */
    public $responses = [];

    /** @var bool Whether redirectAnswer() fails */
    public $failAnswer = false;

    public function redirectAnswer($action, $location, array $fields)
    {
        if ($this->failAnswer) {
            throw new RuntimeException('No answer here');
        }

        return parent::redirectAnswer($action, $location, $fields);
    }

    protected function sentHeaders()
    {
        return $this->sentHeaders;
    }

    protected function headersSent()
    {
        return $this->headersSent;
    }

    protected function respond($body)
    {
        $this->responses[] = $body;
    }
}
