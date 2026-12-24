<?php

/*
 * Unit tests run FetchIt and the setup resolver against this in-memory
 * stand-in for MODX: it covers only what they touch, and follows real MODX
 * where that matters (getOption(), getPropertySet()). Behaviour that needs a
 * real MODX (the parser, FormIt, transport packages) is checked by the
 * integration tests in CI.
 */

define('MODX_CORE_PATH', dirname(__DIR__, 2) . '/core/');

require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

class modX
{
    const SESSION_STATE_UNINITIALIZED = -1;
    const SESSION_STATE_INITIALIZED = 1;

    const LOG_LEVEL_FATAL = 0;
    const LOG_LEVEL_ERROR = 1;
    const LOG_LEVEL_WARN = 2;
    const LOG_LEVEL_INFO = 3;

    /** @var array[] [level, message] of every log() call */
    public $logged = [];

    /** @var array */
    public $options = [
        'core_path' => '/srv/core/',
        'assets_path' => '/srv/assets/',
        'assets_url' => '/assets/',
    ];

    /** @var array */
    public $placeholders = [];

    /** @var FakeLexicon */
    public $lexicon;

    /** @var FakeCacheManager */
    public $cacheManager;

    /** @var FakeResource|null */
    public $resource;

    /** @var string[] */
    public $htmlBlocks = [];

    /** @var FakeSnippet[] */
    public $snippets = [];

    /** @var array|FakeContainer An array on MODX 2, a container on MODX 3 */
    public $services = [];

    /** @var array Objects getService() returns, by name */
    public $legacyServices = [];

    /** @var FakeLoader */
    public static $loader;

    /** @var string As $site_id in core/config/config.inc.php */
    public $site_id = 'modx0123456789abcdef.12345678';

    /** @var array event name => callables the "plugins" run, given ($params, $modx) */
    public $plugins = [];

    /** @var FakeEvent|null The event the plugins run for */
    public $event;

    /** @var string A cache directory of this instance */
    public $cachePath;

    /** @var array[] [event, params] of every invokeEvent() call */
    public $invoked = [];

    /** @var string[] Resource id => the URL makeUrl() gives for it; none for a missing resource */
    public $urls = [];

    /** @var array[] [id, context, args, scheme] of every makeUrl() call */
    public $madeUrls = [];

    public function __construct()
    {
        $this->lexicon = new FakeLexicon();
        $this->cacheManager = new FakeCacheManager();
        $this->context = new FakeContext('web');
    }

    /**
     * As xPDO::getOption(): with $skipEmpty, an empty value in $options
     * falls through to the settings before the default.
     */
    public function getOption($key, $options = null, $default = null, $skipEmpty = false)
    {
        if (is_array($options) && array_key_exists($key, $options) && (!$skipEmpty || $options[$key] !== '')) {
            return $options[$key];
        }
        if (array_key_exists($key, $this->options) && (!$skipEmpty || $this->options[$key] !== '')) {
            return $this->options[$key];
        }

        return $default;
    }

    public function lexicon($key, $params = [])
    {
        $value = isset($this->lexicon->entries[$key]) ? $this->lexicon->entries[$key] : $key;
        foreach ($params as $name => $param) {
            $value = str_replace('[[+' . $name . ']]', $param, $value);
        }

        return $value;
    }

    /**
     * As xPDO getService(): one shared instance per name, keys exactly as
     * given (case matters). xPDO 3 keeps them in the service container.
     */
    /**
     * The classes come from the autoloader of the tests.
     */
    public function loadClass($fqn, $path = '', $ignorePkg = false, $transient = false)
    {
        return class_exists($fqn);
    }

    public function getService($name, $class = '', $path = '', $params = [])
    {
        $class = $class ?: $name;
        if (is_object($this->services)) {
            if (!$this->services->has($name) && class_exists($class)) {
                $this->services->add($name, new $class($this, $params));
            }

            return $this->services->has($name) ? $this->services->get($name) : null;
        }
        if (!isset($this->legacyServices[$name])) {
            if (!class_exists($class)) {
                return null;
            }
            $this->legacyServices[$name] = new $class($this, $params);
        }

        return $this->legacyServices[$name];
    }

    public static function getLoader()
    {
        return self::$loader = self::$loader ?: new FakeLoader();
    }

    public function toJSON($data)
    {
        return json_encode($data);
    }

    /**
     * As modX::makeUrl(): '' for a resource that does not exist; the
     * arguments as a query string.
     */
    public function makeUrl($id, $context = '', $args = '', $scheme = -1, array $options = [])
    {
        $this->madeUrls[] = [$id, $context, $args, $scheme];
        if (!isset($this->urls[$id])) {
            return '';
        }
        $query = is_array($args) ? http_build_query($args) : (string)$args;

        return $this->urls[$id] . ($query !== '' ? '?' . $query : '');
    }

    /**
     * As modX::invokeEvent(): each plugin runs with a fresh $modx->event, and
     * the result is what it passed to $modx->event->output(). What a plugin
     * returns only goes to the error log in MODX.
     */
    public function invokeEvent($event, array $params = [])
    {
        $this->invoked[] = [$event, $params];
        $results = [];
        foreach (isset($this->plugins[$event]) ? $this->plugins[$event] : [] as $plugin) {
            $this->event = new FakeEvent();
            // As modScript::process(): the buffer stays open when the plugin throws.
            ob_start();
            $returned = call_user_func($plugin, $params, $this);
            ob_end_clean();
            if (is_string($returned) && $returned !== '') {
                $this->log(self::LOG_LEVEL_ERROR, "[{$event}]{$returned}");
            }
            $results[] = $this->event->_output;
        }
        $this->event = null;

        return $results;
    }

    public function getCachePath()
    {
        if ($this->cachePath === null) {
            $this->cachePath = sys_get_temp_dir() . '/fetchit-cache-' . uniqid('', true) . '/';
            mkdir($this->cachePath);
        }

        return $this->cachePath;
    }

    /**
     * Remove the cache directory of this instance.
     */
    public function removeCache()
    {
        if ($this->cachePath === null || !is_dir($this->cachePath)) {
            return;
        }
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->cachePath, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->cachePath);
    }

    public function setPlaceholder($key, $value)
    {
        $this->placeholders[$key] = $value;
    }

    public function unsetPlaceholder($key)
    {
        unset($this->placeholders[$key]);
    }

    /** @var string[] As modX: the scripts for the end of <body>, for <head>, and the sources already registered */
    public $jscripts = [];
    public $sjscripts = [];
    public $loadedjscripts = [];

    /**
     * As modX::regClientScript(): a source is registered once.
     */
    public function regClientScript($src, $plaintext = false)
    {
        if (!empty($this->loadedjscripts[$src])) {
            return;
        }
        $this->loadedjscripts[$src] = true;
        $this->jscripts[count($this->jscripts)] = $plaintext ? $src : '<script src="' . $src . '"></script>';
    }

    public function regClientStartupScript($src)
    {
        if (!empty($this->loadedjscripts[$src])) {
            return;
        }
        $this->loadedjscripts[$src] = true;
        $this->sjscripts[count($this->sjscripts)] = '<script src="' . $src . '"></script>';
    }

    public function log($level, $message)
    {
        $this->logged[] = [$level, $message];
    }

    /** @var PDO|null The database of prepare(); the store tests set it */
    public $pdo;

    /**
     * As xPDO::prepare().
     */
    public function prepare($sql)
    {
        return $this->pdo->prepare($sql);
    }

    /**
     * As xPDO::errorInfo().
     */
    public function errorInfo()
    {
        return $this->pdo->errorInfo();
    }

    /**
     * As xPDO::escape(): the identifier quotes of the driver.
     */
    public function escape($string)
    {
        switch ($this->pdo ? $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME) : '') {
            case 'mysql':
                return '`' . $string . '`';
            case 'sqlsrv':
                return '[' . $string . ']';
            default:
                return '"' . $string . '"';
        }
    }

    public function regClientHTMLBlock($html)
    {
        $this->htmlBlocks[] = $html;
    }

    /** @var FakeSetting[] System settings getObject() finds, by key */
    public $settings = [];

    /** @var FakeResource[] Resources getObject() finds, by id */
    public $resources = [];

    /** @var FakeContext The current context */
    public $context;

    /** @var string[] Contexts the visitor may not load */
    public $closedContexts = [];

    /** @var string[] Contexts that cannot be prepared */
    public $brokenContexts = [];

    /** @var array[] context => the permissions the visitor has there */
    public $permissions = [];

    /** @var int */
    public $sessionState = self::SESSION_STATE_INITIALIZED;

    /**
     * As modX::switchContext(): false, and the old context stays, when the
     * visitor may not load the new one; no context at all when the new one
     * could not be prepared.
     */
    public function switchContext($key)
    {
        if ($key === $this->context->key || in_array($key, $this->closedContexts, true)) {
            return false;
        }
        if (in_array($key, $this->brokenContexts, true)) {
            $this->context = null;

            return false;
        }
        $this->context = new FakeContext($key);

        return true;
    }

    public function getSessionState()
    {
        return $this->sessionState;
    }

    /**
     * As modAccessibleObject::checkPolicy(): everything is allowed without
     * a session.
     */
    public function hasPermission($permission)
    {
        return $this->sessionState !== self::SESSION_STATE_INITIALIZED
            || in_array($permission, isset($this->permissions[$this->context->key]) ? $this->permissions[$this->context->key] : [], true);
    }

    public function getChunk($name, array $properties = [])
    {
        return '<form></form>';
    }

    public function newQuery($class, array $criteria)
    {
        return new FakeQuery($class, $criteria);
    }

    /**
     * As xPDO::getValue(): false when there is no row.
     */
    public function getValue(FakeQuery $query)
    {
        $id = $query->criteria['id'];

        return isset($this->resources[$id]) ? $this->resources[$id]->get($query->column) : false;
    }

    public function getObject($class, $criteria)
    {
        if ($class === 'modSnippet' && isset($this->snippets[$criteria['name']])) {
            return $this->snippets[$criteria['name']];
        }
        if ($class === 'modSystemSetting' && isset($this->settings[$criteria['key']])) {
            return $this->settings[$criteria['key']];
        }
        if ($class === 'modResource' && isset($this->resources[$criteria])) {
            // As modAccessibleObject::_loadInstance().
            return $this->resources[$criteria]->checkPolicy('load') ? $this->resources[$criteria] : null;
        }

        return null;
    }
}

/**
 * The MODX 3 service container: add() takes an object or a factory closure,
 * and get() always returns the same instance.
 */
class FakeContainer
{
    /** @var array */
    private $entries = [];

    public function has($id)
    {
        return array_key_exists($id, $this->entries);
    }

    public function add($id, $value)
    {
        $this->entries[$id] = $value;
    }

    public function get($id)
    {
        if ($this->entries[$id] instanceof Closure) {
            $this->entries[$id] = call_user_func($this->entries[$id]);
        }

        return $this->entries[$id];
    }
}

class FakeEvent
{
    /** @var mixed As modSystemEvent::$_output */
    public $_output = '';

    /** @var string */
    public $activePlugin = 'Test';

    /**
     * As modSystemEvent::output(): the first output is kept as it is, later
     * ones are appended.
     */
    public function output($output)
    {
        if ($this->_output === '') {
            $this->_output = $output;
        } else {
            $this->_output .= $output;
        }
    }
}

class FakeSetting
{
    /** @var array */
    public $fields;

    /** @var bool */
    public $saved = false;

    public function __construct($key, $value)
    {
        $this->fields = ['key' => $key, 'value' => $value];
    }

    public function get($field)
    {
        return $this->fields[$field];
    }

    public function set($field, $value)
    {
        $this->fields[$field] = $value;
    }

    public function save()
    {
        return $this->saved = true;
    }
}

class FakeLoader
{
    /** @var array prefix => path */
    public $psr4 = [];

    public function addPsr4($prefix, $path)
    {
        $this->psr4[$prefix] = $path;
    }
}

class FakeLexicon
{
    /** @var array */
    public $entries = [
        'fetchit_err_snippet_nf' => 'Snippet "[[+name]]" not found',
    ];

    /** @var string[] */
    public $loaded = [];

    public function load($topic)
    {
        $this->loaded[] = $topic;
    }
}

class FakeCacheManager
{
    /** @var array */
    public $items = [];

    /** @var bool false makes set() fail, as with an unwritable cache */
    public $writable = true;

    /** @var array key => lifetime of the last set() */
    public $lifetimes = [];

    /**
     * As xPDOCacheManager::set(), which takes the value by reference: a
     * literal there is a fatal error on a real site.
     */
    public function set($key, &$value, $lifetime = 0)
    {
        if (!$this->writable) {
            return false;
        }
        $this->items[$key] = $value;
        $this->lifetimes[$key] = $lifetime;

        return true;
    }

    public function get($key)
    {
        return isset($this->items[$key]) ? $this->items[$key] : null;
    }

    /** @var array[] The arguments of every refresh() call */
    public $refreshed = [];

    public function refresh(array $providers = [])
    {
        $this->refreshed[] = $providers;

        return true;
    }

    public function delete($key)
    {
        unset($this->items[$key]);

        return true;
    }
}

class FakeQuery
{
    /** @var string */
    public $class;

    /** @var array */
    public $criteria;

    /** @var string */
    public $column;

    public function __construct($class, array $criteria)
    {
        $this->class = $class;
        $this->criteria = $criteria;
    }

    public function select($column)
    {
        $this->column = $column;
    }

    public function prepare()
    {
        return $this;
    }
}

class FakeContext
{
    /** @var string */
    public $key;

    public function __construct($key)
    {
        $this->key = $key;
    }

    public function get($field)
    {
        return $field === 'key' ? $this->key : null;
    }
}

class FakeResource
{
    /** @var int */
    public $id;

    /** @var string */
    public $_output = '';

    /** @var array */
    public $fields;

    /** @var modX|null With it the policies are those of the current context */
    public $modx;

    /** @var array[] context => the policies the visitor has there; all by default */
    public $policies = [];

    public function __construct($id, array $fields = [])
    {
        $this->id = $id;
        $this->fields = $fields + ['published' => 1, 'deleted' => 0, 'context_key' => 'web'];
    }

    public function get($field)
    {
        if ($field === 'id') {
            return $this->id;
        }

        return isset($this->fields[$field]) ? $this->fields[$field] : null;
    }

    public function checkPolicy($policy)
    {
        $context = $this->modx ? $this->modx->context->key : '';

        return !isset($this->policies[$context]) || in_array($policy, $this->policies[$context], true);
    }
}

/*
 * Like LocalizatorResourceTVWrapper: every property goes through __get() and
 * __set(), so a reference to one of them does not reach the wrapped resource.
 */
class FakeWrappedResource
{
    /** @var FakeResource */
    protected $resource;

    public function __construct(FakeResource $resource)
    {
        $this->resource = $resource;
    }

    public function __get($name)
    {
        return $this->resource->$name;
    }

    public function __set($name, $value)
    {
        $this->resource->$name = $value;
    }

    public function __call($name, $arguments)
    {
        return call_user_func_array([$this->resource, $name], $arguments);
    }
}

class FakeSnippet
{
    /** @var string */
    public $name;

    /** @var bool */
    public $_cacheable = true;

    /** @var bool */
    public $_processed = true;

    /** @var array */
    public $properties = [];

    /** @var array */
    public $propertySets = [];

    /** @var array|null The properties the last process() call received */
    public $received;

    /** @var int|null How many times a counting handler of a test ran */
    public $runs;

    /** @var callable */
    private $handler;

    public function __construct($name, callable $handler)
    {
        $this->name = $name;
        $this->handler = $handler;
    }

    public function getProperties()
    {
        return $this->properties;
    }

    /**
     * As modElement::getPropertySet(): null for a set that does not exist.
     */
    public function getPropertySet($set)
    {
        return isset($this->propertySets[$set]) ? $this->propertySets[$set] : null;
    }

    /** @var array|null $_POST as the last process() call saw it, as FormIt reads it */
    public $seenPost;

    /** @var callable|null Runs in process(), before the handler */
    public $onProcess;

    public function process($properties)
    {
        $this->received = $properties;
        $this->seenPost = $_POST;
        if ($this->onProcess) {
            call_user_func($this->onProcess);
        }

        return call_user_func($this->handler, $properties);
    }
}

class xPDOTransport
{
    const PACKAGE_ACTION = 'package_action';
    const ACTION_INSTALL = 0;
    const ACTION_UPGRADE = 1;
    const ACTION_UNINSTALL = 2;

    /** @var modX */
    public $xpdo;
}

/**
 * A modX with a database for the store tests: the one in FETCHIT_TEST_DSN
 * (with FETCHIT_TEST_USER and FETCHIT_TEST_PASSWORD), or SQLite in memory.
 */
function fetchit_test_modx($errorMode = PDO::ERRMODE_SILENT)
{
    $modx = new modX();
    $modx->pdo = new PDO(
        getenv('FETCHIT_TEST_DSN') ?: 'sqlite::memory:',
        getenv('FETCHIT_TEST_USER') ?: null,
        getenv('FETCHIT_TEST_PASSWORD') ?: null
    );
    $modx->pdo->setAttribute(PDO::ATTR_ERRMODE, $errorMode);
    $modx->options['table_prefix'] = 'fetchit_test_';

    return $modx;
}

require_once MODX_CORE_PATH . 'components/fetchit/model/fetchit.class.php';
