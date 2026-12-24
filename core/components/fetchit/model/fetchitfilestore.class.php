<?php

/**
 * The store of FetchItGuard in files. Under core/cache/fetchit/, which "Clear
 * cache" does not touch: a mark file per used token (tokens/), created
 * atomically, the properties of forms (forms/), the answers to submissions
 * (answers/) and the tallies of each day (tallies/). A rate counter lives in
 * the MODX cache: approximate, and reset by "Clear cache". Each server has its own files;
 * FetchItDbStore is for several.
 */
class FetchItFileStore implements FetchItStore
{
    /** The start of a form file: run through the web, it outputs nothing */
    const HIDE = "<?php exit; ?>\n";

    /** @var modX */
    protected $modx;

    /** @var callable Logs a problem, given what went wrong */
    protected $log;

    /** @var int Seconds a mark lives */
    protected $ttl;

    /** @var bool Whether a form file that cannot be read was logged in this request */
    protected $unreadable = false;

    /** @var bool Whether an answer file that cannot be read was logged in this request */
    protected $unreadableAnswer = false;


    /**
     * @param modX $modx
     * @param callable $log
     * @param int $ttl
     */
    public function __construct($modx, callable $log, $ttl)
    {
        $this->modx = $modx;
        $this->log = $log;
        $this->ttl = (int)$ttl;
    }


    /**
     * The mark is a file created with fopen(..., 'x'), so of two requests
     * with one token only one wins. $expires is not needed: prune() goes by
     * the age of the file.
     *
     * {@inheritdoc}
     */
    public function mark($nonce, $expires)
    {
        $dir = $this->path() . substr($nonce, 0, 2) . '/';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            call_user_func($this->log, "could not create {$dir}; forms are refused until it is writable");

            return self::FAILED;
        }

        $handle = @fopen($dir . $nonce, 'x');
        if ($handle === false) {
            if (file_exists($dir . $nonce)) {
                return self::USED;
            }
            call_user_func($this->log, "could not write to {$dir}; forms are refused until it is writable");

            return self::FAILED;
        }
        fclose($handle);

        // Now and then, drop the marks of tokens that expired anyway.
        if (mt_rand(1, 100) === 1) {
            $this->prune(time());
        }

        return self::MARKED;
    }


    /**
     * {@inheritdoc}
     */
    public function hit($key, $window, $now)
    {
        $key = 'fetchit/rate/' . $key;
        $count = $this->modx->cacheManager->get($key);
        if (!is_array($count) || $now - $count['since'] >= $window) {
            $count = ['since' => $now, 'count' => 0];
        }
        $count['count']++;
        if (!$this->modx->cacheManager->set($key, $count, $window)) {
            return null;
        }

        return $count['count'];
    }


    /**
     * A file under core/cache/fetchit/forms/, which "Clear cache" does not
     * touch, written once: the action key is a hash of the properties. A
     * render a day later keeps it for FORM_TTL more.
     *
     * {@inheritdoc}
     */
    public function saveForm($action, $json, $now)
    {
        $file = $this->formFile($action);
        $time = @filemtime($file);
        if ($time !== false) {
            if ($now - $time > 86400) {
                @touch($file, $now);
            }

            return true;
        }

        $dir = dirname($file) . '/';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            call_user_func($this->log, "could not create {$dir}; forms from a full-page cache are not found");

            return false;
        }
        // A whole file or none: a submission may read it meanwhile. A
        // leftover ends with .php too, so the web server runs its exit.
        $temporary = $dir . '.' . $action . '.' . bin2hex(random_bytes(4)) . '.php';
        if (@file_put_contents($temporary, self::HIDE . $json) === false || !@rename($temporary, $file)) {
            @unlink($temporary);
            call_user_func($this->log, "could not write to {$dir}; forms from a full-page cache are not found");

            return false;
        }
        @touch($file, $now);

        if (mt_rand(1, 100) === 1) {
            $this->pruneForms(sprintf('%02x', mt_rand(0, 255)), $now);
        }

        return true;
    }


    /**
     * No file: null. A file that cannot be read or does not start with HIDE
     * (not written by saveForm()): false, logged once per request.
     *
     * {@inheritdoc}
     */
    public function loadForm($action)
    {
        $file = $this->formFile($action);
        if (!file_exists($file)) {
            return null;
        }
        $content = @file_get_contents($file);
        if ($content === false || strpos($content, self::HIDE) !== 0) {
            if (!$this->unreadable) {
                $this->unreadable = true;
                call_user_func($this->log, "the properties of form " . substr($action, 0, 8) . " in {$file} cannot be read;"
                    . ' the form is answered with fetchit_err_store');
            }

            return false;
        }

        return substr($content, strlen(self::HIDE));
    }


    /**
     * The file of the properties of a form.
     *
     * @param string $action 32 hex characters
     *
     * @return string
     */
    public function formFile($action)
    {
        return $this->modx->getCachePath() . 'fetchit/forms/' . substr($action, 0, 2) . '/' . $action . '.php';
    }


    /**
     * Delete the forms of one shard not rendered for FORM_TTL.
     *
     * @param string $shard Two hex characters
     * @param int $now
     */
    public function pruneForms($shard, $now)
    {
        $dir = $this->modx->getCachePath() . 'fetchit/forms/' . $shard . '/';
        if (!is_dir($dir)) {
            return;
        }
        $handle = @opendir($dir);
        if ($handle === false) {
            return;
        }
        $before = $now - self::FORM_TTL;
        while (($file = readdir($handle)) !== false) {
            if ($file !== '.' && $file !== '..' && @filemtime($dir . $file) < $before) {
                @unlink($dir . $file);
            }
        }
        closedir($handle);
    }


    /**
     * The key is a file created with fopen(..., 'x'), so of two attempts of
     * one submission only one is processed. Its time is $now: a file older
     * than ANSWER_TTL is free again.
     *
     * {@inheritdoc}
     */
    public function claim($key, $now)
    {
        $file = $this->answerFile($key);
        $dir = dirname($file) . '/';
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            call_user_func($this->log, "could not create {$dir}; a retry of a form may process it twice");

            return self::FAILED;
        }

        for ($attempt = 0; $attempt < 2; $attempt++) {
            $handle = @fopen($file, 'x');
            if ($handle !== false) {
                $written = fwrite($handle, self::HIDE);
                fclose($handle);
                if ($written !== strlen(self::HIDE)) {
                    @unlink($file);
                    break;
                }
                @touch($file, $now);

                if (mt_rand(1, 100) === 1) {
                    $this->pruneAnswers(sprintf('%02x', mt_rand(0, 255)), $now);
                }

                return self::MARKED;
            }
            $time = @filemtime($file);
            if ($time === false) {
                break;
            }
            if ($time >= $now - self::ANSWER_TTL || $attempt === 1) {
                return self::USED;
            }
            // A submission of more than an hour ago: its key is free again.
            @unlink($file);
        }
        call_user_func($this->log, "could not write to {$dir}; a retry of a form may process it twice");

        return self::FAILED;
    }


    /**
     * A whole file or none: a retry may read it meanwhile.
     *
     * {@inheritdoc}
     */
    public function saveAnswer($key, $json, $now)
    {
        $file = $this->answerFile($key);
        $dir = dirname($file) . '/';
        $temporary = $dir . '.' . $key . '.' . bin2hex(random_bytes(4)) . '.php';
        if (!is_dir($dir) || @file_put_contents($temporary, self::HIDE . $json) === false || !@rename($temporary, $file)) {
            @unlink($temporary);
            call_user_func($this->log, "could not write to {$dir}; a retry of a form is answered that it is still processed");

            return false;
        }
        @touch($file, $now);

        return true;
    }


    /**
     * No file, or one older than ANSWER_TTL: null. An empty file was just
     * created by claim(), which writes HIDE next: taken, ''. A file that
     * cannot be read or does not start with HIDE: false, logged once per
     * request.
     *
     * {@inheritdoc}
     */
    public function loadAnswer($key, $now)
    {
        $file = $this->answerFile($key);
        $time = @filemtime($file);
        if ($time === false || $time < $now - self::ANSWER_TTL) {
            return null;
        }
        $content = @file_get_contents($file);
        if ($content === '') {
            return '';
        }
        if ($content === false || strpos($content, self::HIDE) !== 0) {
            if (!$this->unreadableAnswer) {
                $this->unreadableAnswer = true;
                call_user_func($this->log, "the answer in {$file} cannot be read; a retry of a form may process it twice");
            }

            return false;
        }

        return substr($content, strlen(self::HIDE));
    }


    /**
     * Only a file without an answer is deleted.
     *
     * {@inheritdoc}
     */
    public function release($key)
    {
        $file = $this->answerFile($key);
        if (!file_exists($file)) {
            return true;
        }
        $content = @file_get_contents($file);
        if ($content !== '' && $content !== self::HIDE) {
            if ($content !== false) {
                return true;
            }
            call_user_func($this->log, "the answer in {$file} cannot be read; a retry of a form is answered that it is still processed");

            return false;
        }
        if (!@unlink($file) && file_exists($file)) {
            call_user_func($this->log, "could not delete {$file}; a retry of a form is answered that it is still processed");

            return false;
        }

        return true;
    }


    /**
     * The file of the answer to a submission, under
     * core/cache/fetchit/answers/, which "Clear cache" does not touch.
     *
     * @param string $key 64 hex characters
     *
     * @return string
     */
    public function answerFile($key)
    {
        return $this->modx->getCachePath() . 'fetchit/answers/' . substr($key, 0, 2) . '/' . $key . '.php';
    }


    /**
     * Delete the answers of one shard older than ANSWER_TTL.
     *
     * @param string $shard Two hex characters
     * @param int $now
     */
    public function pruneAnswers($shard, $now)
    {
        $dir = $this->modx->getCachePath() . 'fetchit/answers/' . $shard . '/';
        if (!is_dir($dir)) {
            return;
        }
        $handle = @opendir($dir);
        if ($handle === false) {
            return;
        }
        $before = $now - self::ANSWER_TTL;
        while (($file = readdir($handle)) !== false) {
            if ($file !== '.' && $file !== '..' && @filemtime($dir . $file) < $before) {
                @unlink($dir . $file);
            }
        }
        closedir($handle);
    }


    /**
     * A file per day under core/cache/fetchit/tallies/, which "Clear cache"
     * does not touch. Locked while it is updated, so no submission is lost;
     * its size does not depend on their number. The first one of a day drops
     * the days that have expired.
     *
     * {@inheritdoc}
     */
    public function tally($day, $name, $now)
    {
        $dir = $this->tallyPath();
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            // Another request may have just created the parent, which fails a recursive mkdir().
            @mkdir($dir, 0775, true);
        }
        $handle = @fopen($dir . $day . '.php', 'c+');
        if ($handle === false || !flock($handle, LOCK_EX)) {
            call_user_func($this->log, "could not write to {$dir}; the counters of the dashboard widget miss submissions");

            return;
        }
        $content = stream_get_contents($handle);
        $tallies = $this->decodeTallies($content);
        if ($tallies === null) {
            call_user_func($this->log, "the counters in {$dir}{$day}.php cannot be read; the day is counted anew");
            $tallies = [];
        }
        $tallies[$name] = (isset($tallies[$name]) ? $tallies[$name] : 0) + 1;
        $new = self::HIDE . json_encode($tallies);
        rewind($handle);
        // Cut only after a whole write: on a full disk it would add zero bytes.
        $written = @fwrite($handle, $new) === strlen($new) && ftruncate($handle, strlen($new));
        fclose($handle);
        if (!$written) {
            call_user_func($this->log, "could not write to {$dir}; the counters of the dashboard widget miss submissions");

            return;
        }

        if ($content === '') {
            $oldest = date('Y-m-d', $now - self::TALLY_TTL);
            foreach (glob($dir . '*.php') ?: [] as $file) {
                if (basename($file, '.php') < $oldest) {
                    @unlink($file);
                }
            }
        }
    }


    /**
     * {@inheritdoc}
     */
    public function tallies()
    {
        $dir = $this->tallyPath();
        if (!file_exists(rtrim($dir, '/'))) {
            return [];
        }
        // Not writable: the days since then would show as zeros.
        $files = is_dir($dir) && is_writable($dir) ? @scandir($dir) : false;
        if ($files === false) {
            call_user_func($this->log, "{$dir} cannot be read or written; the dashboard widget shows no counters");

            return null;
        }

        $tallies = [];
        foreach (preg_grep('/^\d{4}-\d\d-\d\d\.php$/D', $files) as $file) {
            $handle = @fopen($dir . $file, 'r');
            if ($handle === false && !file_exists($dir . $file)) {
                // The first tally of a day has just dropped it.
                continue;
            }
            $counts = $handle !== false && flock($handle, LOCK_SH) ? $this->decodeTallies(stream_get_contents($handle)) : null;
            if ($handle !== false) {
                fclose($handle);
            }
            if ($counts === null) {
                call_user_func($this->log, "the counters in {$dir}{$file} cannot be read; the dashboard widget shows no counters");

                return null;
            }
            $tallies[basename($file, '.php')] = $counts;
        }

        return $tallies;
    }


    /**
     * The tallies in the content of a file; an empty one was just created.
     *
     * @param string|false $content
     *
     * @return int[]|null null when they cannot be read
     */
    protected function decodeTallies($content)
    {
        if ($content === '') {
            return [];
        }
        if ($content === false || strpos($content, self::HIDE) !== 0) {
            return null;
        }
        $tallies = json_decode(substr($content, strlen(self::HIDE)), true);

        return is_array($tallies) ? array_map('intval', $tallies) : null;
    }


    /**
     * One random shard of the marks, one of the forms and one of the answers,
     * so that one run stays small however many there are. The tallies are not
     * here: tally() drops the old days itself.
     *
     * {@inheritdoc}
     */
    public function prune($now)
    {
        $this->pruneShard(sprintf('%02x', mt_rand(0, 255)));
        $this->pruneForms(sprintf('%02x', mt_rand(0, 255)), $now);
        $this->pruneAnswers(sprintf('%02x', mt_rand(0, 255)), $now);
    }


    /**
     * Delete the marks older than the token lifetime from one shard.
     *
     * @param string $shard Two hex characters
     */
    public function pruneShard($shard)
    {
        $dir = $this->path() . $shard . '/';
        if (!is_dir($dir)) {
            return;
        }
        $handle = @opendir($dir);
        if ($handle === false) {
            return;
        }
        $before = time() - $this->ttl - 60;
        while (($file = readdir($handle)) !== false) {
            if ($file[0] !== '.' && @filemtime($dir . $file) < $before) {
                @unlink($dir . $file);
            }
        }
        closedir($handle);
    }


    /**
     * {@inheritdoc}
     */
    public function strict()
    {
        return false;
    }


    /**
     * The directory of the tallies.
     *
     * @return string
     */
    protected function tallyPath()
    {
        return $this->modx->getCachePath() . 'fetchit/tallies/';
    }


    /**
     * The directory of the marks.
     *
     * @return string
     */
    public function path()
    {
        return $this->modx->getCachePath() . 'fetchit/tokens/';
    }
}
