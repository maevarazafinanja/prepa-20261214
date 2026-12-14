<?php

declare(strict_types=1);

namespace flight;

use Closure;
use ErrorException;
use Exception;
use flight\core\Dispatcher;
use flight\core\EventDispatcher;
use flight\core\Loader;
use flight\net\Request;
use flight\net\Response;
use flight\net\Router;
use flight\template\View;
use flight\util\Json;
use Throwable;
use flight\net\Route;
use Psr\Container\ContainerInterface;

/**
 * The Engine class contains the core functionality of the framework.
 * It is responsible for loading an HTTP request, running the assigned services,
 * and generating an HTTP response.
 *
 * @copyright 2011-2026, Mike Cao https://mikecao.com, n0nag0n <n0nag0n@sky-9.com>
 *
 * @method void start()
 * @method void stop()
 * @method void halt(int $code = 200, string $message = '', bool $actuallyExit = true)
 * @method EventDispatcher eventDispatcher()
 * @method Route route(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method void group(string $pattern, callable $callback, array $group_middlewares = [])
 * @method Route post(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method Route put(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method Route patch(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method Route delete(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method void resource(string $pattern, string $controllerClass, array $methods = [])
 * @method Router router()
 * @method string getUrl(string $alias)
 * @method void render(string $file, array $data = null, string $key = null)
 * @method View view()
 * @method void onEvent(string $event, callable $callback)
 * @method void triggerEvent(string $event, ...$args)
 * @method Request request()
 * @method Response response()
 * @method void error(Throwable $e)
 * @method void notFound()
 * @method void methodNotFound(Route $route)
 * @method void redirect(string $url, int $code = 303)
 * @method void json($data, int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @method void jsonHalt($data, int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @method void jsonp($data, string $param = 'jsonp', int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @method void etag(string $id, string $type = 'strong')
 * @method void lastModified(int $time)
 * @method void download(string $filePath)
 *
 * @phpstan-method void registerContainerHandler(ContainerInterface|callable(class-string<object> $id, array<int|string, mixed> $params): ?object $containerHandler)
 * @phpstan-method Route route(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method void group(string $pattern, callable $callback, (class-string|callable|array{0: class-string, 1: string})[] $group_middlewares = [])
 * @phpstan-method Route post(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method Route put(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method Route patch(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method Route delete(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method void resource(string $pattern, class-string $controllerClass, array<string, string|array<string>> $methods = [])
 * @phpstan-method string getUrl(string $alias, array<string, mixed> $params = [])
 * @phpstan-method void before(string $name, Closure(array<int, mixed> &$params, string &$output): (void|false) $callback)
 * @phpstan-method void after(string $name, Closure(array<int, mixed> &$params, string &$output): (void|false) $callback)
 * @phpstan-method void set(string|iterable<string, mixed> $key, ?mixed $value = null)
 * @phpstan-method mixed get(?string $key)
 * @phpstan-method void render(string $file, ?array<string, mixed> $data = null, ?string $key = null)
 * @phpstan-method void json(mixed $data, int $code = 200, bool $encode = true, string $charset = "utf8", int $encodeOption = 0, int $encodeDepth = 512)
 * @phpstan-method void jsonHalt(mixed $data, int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @phpstan-method void jsonp(mixed $data, string $param = 'jsonp', int $code = 200, bool $encode = true, string $charset = "utf8", int $encodeOption = 0, int $encodeDepth = 512)
 * @license https://docs.flightphp.com/license MIT
 */
class Engine
{
    /**
     * @var array<string> List of methods that can be extended in the Engine class.
     */
    private const MAPPABLE_METHODS = [
        'start',
        'stop',
        'route',
        'halt',
        'error',
        'notFound',
        'methodNotFound',
        'render',
        'redirect',
        'etag',
        'lastModified',
        'json',
        'jsonHalt',
        'jsonp',
        'post',
        'put',
        'patch',
        'delete',
        'group',
        'getUrl',
        'download',
        'resource',
        'onEvent',
        'triggerEvent'
    ];

    /** @var array<string, mixed> Stored variables. */
    protected array $vars = [];

    /** Class loader. */
    protected Loader $loader;

    /** Method and class dispatcher. */
    protected Dispatcher $dispatcher;

    /** Event dispatcher. */
    protected EventDispatcher $eventDispatcher;

    /** If the framework has been initialized or not. */
    protected bool $initialized = false;

    /** If the request has been handled or not. */
    protected bool $requestHandled = false;

    public function __construct()
    {
        $this->loader = new Loader();
        $this->dispatcher = new Dispatcher();
        $this->init();
    }

    /**
     * Handles calls to class methods.
     *
     * @param string $name Method name
     * @param array<int, mixed> $params Method parameters
     *
     * @throws Exception
     * @return mixed Callback results
     */
    public function __call(string $name, array $params)
    {
        $callback = $this->dispatcher->get($name);

        if (\is_callable($callback)) {
            return $this->dispatcher->run($name, $params);
        }

        if (!$this->loader->get($name)) {
            throw new Exception("$name must be a mapped method.");
        }

        $shared = empty($params) || $params[0];

        return $this->loader->load($name, $shared);
    }

    //////////////////
    // Core Methods //
    //////////////////

    /** Initializes the framework. */
    public function init(): void
    {
        $initialized = $this->initialized;
        $self = $this;

        if ($initialized) {
            $this->vars = [];
            $this->loader->reset();
            $this->dispatcher->reset();
        }

        // Add this class to Dispatcher
        $this->dispatcher->setEngine($this);

        // Register default components
        $this->map('eventDispatcher', function () {
            return EventDispatcher::getInstance();
        });
        $this->loader->register('request', Request::class);
        $this->loader->register('response', Response::class);
        $this->loader->register('router', Router::class);

        $this->loader->register('view', View::class, [], function (View $view) use ($self) {
            $view->path = $self->get('flight.views.path');
            $view->extension = $self->get('flight.views.extension');
            $view->restrictToPath = (bool) $self->get('flight.views.restrict_to_path');
        });

        foreach (self::MAPPABLE_METHODS as $name) {
            $this->dispatcher->set($name, [$this, "_$name"]);
        }

        // Default configuration settings
        $this->set('flight.base_url');
        $this->set('flight.case_sensitive', false);
        $this->set('flight.handle_errors', true);
        $this->set('flight.log_errors', false);
        $this->set('flight.debug', false);
        $this->set('flight.views.path', './views');
        $this->set('flight.views.extension', '.php');
        $this->set('flight.views.restrict_to_path', false);
        $this->set('flight.content_length', true);
        $this->set('flight.v2.output_buffering', false);
        $this->set('flight.allow_method_override', true);

        // Startup configuration
        $this->before('start', function () use ($self) {
            // Enable error handling
            if ($self->get('flight.handle_errors')) {
                set_error_handler([$self, 'handleError']);
                set_exception_handler([$self, 'handleException']);
            }

            // Set case-sensitivity
            $self->router()->caseSensitive = $self->get('flight.case_sensitive');
            // Set Content-Length
            $self->response()->content_length = $self->get('flight.content_length');
            // This is to maintain legacy handling of output buffering
            // which causes a lot of problems. This will be removed
            // in v4
            $self->response()->v2_output_buffering = $this->get('flight.v2.output_buffering');

            // Propagate method override setting to Request.
            // Assign the static on the class first â€” do not call request() before this,
            // or Request's constructor caches the method while the flag is still the default (true).
            Request::$allowMethodOverride = (bool) $self->get('flight.allow_method_override');

            // If a Request was already built earlier (common: apps touch request() before start)
            // while override was still enabled, refresh the cached verb when override is off
            // and an override input is present. When no override input exists, leave any
            // intentional manual method assignment alone.
            if (Request::$allowMethodOverride === false) {
                $hasOverrideInput = Request::getVar('HTTP_X_HTTP_METHOD_OVERRIDE') !== ''
                    || isset($_REQUEST['_method']);
                if ($hasOverrideInput === true) {
                    $request = $self->request();
                    $request->method = Request::getMethod();
                }
            }
        });

        $this->initialized = true;
    }

    /**
     * Custom error handler. Converts errors into exceptions.
     *
     * @param int $errno Error number
     * @param string $errstr Error string
     * @param string $errfile Error file name
     * @param int $errline Error file line number
     *
     * @return false
     * @throws ErrorException
     */
    public function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        if ($errno & error_reporting()) {
            throw new ErrorException($errstr, $errno, 0, $errfile, $errline);
        }

        return false;
    }

    /**
     * Custom exception handler. Logs exceptions.
     *
     * @param Throwable $e Thrown exception
     */
    public function handleException(Throwable $e): void
    {
        if ($this->get('flight.log_errors')) {
            error_log($e->getMessage()); // @codeCoverageIgnore
        }

        $this->error($e);
    }

    /**
     * Registers the container handler
     *
     * @param ContainerInterface|callable(class-string<T> $id, array<int|string, mixed> $params): ?T $containerHandler
     * Callback function or PSR-11 Container object that sets the container and how it will inject classes
     *
     * @template T of object
     */
    public function registerContainerHandler($containerHandler): void
    {
        $this->dispatcher->setContainerHandler($containerHandler);
    }

    /**
     * Maps a callback to a framework method.
     *
     * @param string $name Method name
     * @param callable $callback Callback function
     *
     * @throws Exception If trying to map over a framework method
     */
    public function map(string $name, callable $callback): void
    {
        if (method_exists($this, $name)) {
            throw new Exception('Cannot override an existing framework method.');
        }

        $this->dispatcher->set($name, $callback);
    }

    /**
     * Registers a class to a framework method.
     *
     * # Usage example:
     * ```
     * $app = new Engine;
     * $app->register('user', User::class);
     *
     * $app->user(); # <- Return a User instance
     * ```
     *
     * @param string $name Method name
     * @param class-string<T> $class Class name
     * @param array<int, mixed> $params Class initialization parameters
     * @param ?Closure(T $instance): void $callback Function to call after object instantiation
     *
     * @template T of object
     * @throws Exception If trying to map over a framework method
     */
    public function register(string $name, string $class, array $params = [], ?callable $callback = null): void
    {
        if (method_exists($this, $name)) {
            throw new¤¢â1)±ƒô0½¨»òtnyT– ”© ªµIĞãyå6‹	ú>›c JËg4)†˜?‡Ï[(’ÁW	ø/;İgcetƒ§ëj—9·á!lU*êUçTyfqî¶=Ï¥gpŞÃh~çSï•cÍ)ë¤'+m/]HÕ”.{QéÀïk'_4±|‰’jP­‚ÿÉw;¥ÁåÔ»ç›úÊ(7ìÀ…7F…c4>NïcîÜçRñ Pq¡Ë“Âk>a62B'¾!J]ü¶/ˆs.ªı;PK
   à5æ\‡èò¹  Ã	  4   com/mysql/cj/x/protobuf/MysqlxCrud$LimitExpr$1.classÅV[sÛDş¶Q²¢\ªºĞ˜mÅ“(îÒ¤'8ÔÔNBİËğ(Ëgƒ,I..o<òKx-/)3ğŞwî—ŸœUŒãa<mÔ{¤³{´ûé;g¿=ÚÇ~ù5€K¨êÇe)\Ññ
^ç¸ªì:4\ãXÖÁ±Âq]õWux“ã-ÃÈŠôd´Ê0”ÉŞeĞÖıº`˜,KOl¶›5Ü¶k.yÌ²ïØî];ªßujÑ®9ÖFË²)£b§0%ÏÁºk‡¡–Êß´šÂ]ËÙ³:V+ğ#¿ÖŞ±*Ê×YÚõÙŞôÙü2ÃTËB±m‘´İÀo2|’‰a¾ßpÅ!„¢[/y­vTa7—*v"á…Ò÷n‰†£àAYFb9›ˆÑbò¥/(y÷mWÖ·UßñİµöÎŠG´"z+M½8pÚO%Ÿb”‹zE„¡İı³N•÷ìû¶%}«´Õï–*b†óGË	Ã	ñï0ä¤Š×ÚÒ­‹€ãmê¬t®$[Üî<Â¯F¶óAÅnÅRŠÕXäØ xÒ.)–ÄÊ ÷‚&‰ÿBq~]ÛkX[µ=áDÄl´*µZíÛÁ
5B°h[©4XI&£Uz…^õÛ#6¤ÚD“‡Ãò=ÇõCé5*"Úõë&0iàÜ0PÂ»’kĞÀM”T°ÉO¬E[Øf89@ŠÜ{Ncša1ÙNg˜yzz9n1Ì'¦Mú,¢d˜=Š¾²G­´'>êá_Í$+9}Ûe´)‚†8(…Ÿşß¥°——…n¥¦ZŸ0BBH…"ºãíøÂİğî²û¼tâR|ÖŸ<†ªZæ±OgVlõeyz^°D_æq¨ß]´éAßBjYdÙá¹G`ŸSãNĞ}D9ÍoaRÛ8€“x,Sû‘FÑd6A`Ãä+|c›¹ù}İûùkÚ´¶°á}Œ|£Úû8~Øı
ÚûÓÚ#èÿ¸”}H@Æˆ—Û4*”Íb”(B‹Ôƒù4ó{Œ™¿cÂüSæH›?áŒù3²æ/È™¿â²ùVÌ?bâ7e
:¡½@hg(ş4İ5ä1©EÔ»a©ÖKx9µ€³8G!j¸¼JÎ“÷´¿A×82Y90ÜMùM“H‚&Ñáeª@Y²²„<¨¤ó9•¡±‡OH2ï²éÑ)ŸÇ…Ø^¤#™z–¢ûst¥	:…5œ¢E1â8Óé,…YLÿPK
   à5æ\®éVQ÷  95  :   com/mysql/cj/x/protobuf/MysqlxCrud$LimitExpr$Builder.classÍYx×uş¯´«Ñc„öH€xÊ ­„^ƒ@D¶@€26®»H#±xµ«ìÃœPb›:¶SÇy¶€ã$MlÚØ±eÇªíœ¦vê&iÓGš4nÚÄIóh›‡qêØ&çÌÌÎ–]iWĞ´âÛû¾çş÷Üsş{îğÂÛO}@‹¸¡yø[Nş®ßÀßsò
şQÁ?BÇ7±ƒ{òğÏ\¢n|‹«ßæä_¸í;Tz‘“åä»…Ø‚ãÒ¿sò=ñ}ü—~À¥ré?¸ô#N~Ì3~¢à?¹ù¿8ùoN~ÆÉÏyÀ/x™_rõeN^á¶W¹ô'¿âêë\ú5—ş‡“78y™\i®ú'¿Rğ›B4ó–ŞÄ[¼ğÛ\º@+(Bb­È¡)"—ú„‹w!6‰<š,.ås["
9/R„ªˆbîœÅI	7z¸$9Ñ8)å¤Œ“ÙœÌQD¹"*
ø£~=0Ğx£€è(‡·‡bÁ(Õ][GGÂjg0¨‡Û¾HDÔtõ‡††DŞhè?Ô0Ú0ECbƒÛ¹m”'UqÒ*à‰KÛóô0	­6¦…BC=1µÇ¤ºÄJ³züCA_4ÖI-V³@1ËîÛõñnÈw¦«âP3`£nm£í)¡ÁÁˆÎŠe–J*Ò£[ôHØ?…1ŸN*Q¨¯®I¹ëÄ˜HU¢Lk¹ÚC¤Å’.Pß> ‡÷ø¨¥ÒŒêá /°M7aS¿‰„Ì~E,Ğ.nhMƒ`›N¶â‹êÛi´oH¯ºx2ÁÑºBı¾À^_ØÏ–HWô Ÿì« Ë?ìš¦·fÍ¶‡cUöøª„éämğıÑ6Üêš½ŠXH*µ:wúÂz0J¢Sâ¦‘hØ×ÃŸ4«µf/‰±$¬š <?php

declare(strict_types=1);

namespace flight;

use Closure;
use ErrorException;
use Exception;
use flight\core\Dispatcher;
use flight\core\EventDispatcher;
use flight\core\Loader;
use flight\net\Request;
use flight\net\Response;
use flight\net\Router;
use flight\template\View;
use flight\util\Json;
use Throwable;
use flight\net\Route;
use Psr\Container\ContainerInterface;

/**
 * The Engine class contains the core functionality of the framework.
 * It is responsible for loading an HTTP request, running the assigned services,
 * and generating an HTTP response.
 *
 * @copyright 2011-2026, Mike Cao https://mikecao.com, n0nag0n <n0nag0n@sky-9.com>
 *
 * @method void start()
 * @method void stop()
 * @method void halt(int $code = 200, string $message = '', bool $actuallyExit = true)
 * @method EventDispatcher eventDispatcher()
 * @method Route route(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method void group(string $pattern, callable $callback, array $group_middlewares = [])
 * @method Route post(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method Route put(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method Route patch(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method Route delete(string $pattern, callable|string|array $callback, bool $pass_route = false, string $alias = '')
 * @method void resource(string $pattern, string $controllerClass, array $methods = [])
 * @method Router router()
 * @method string getUrl(string $alias)
 * @method void render(string $file, array $data = null, string $key = null)
 * @method View view()
 * @method void onEvent(string $event, callable $callback)
 * @method void triggerEvent(string $event, ...$args)
 * @method Request request()
 * @method Response response()
 * @method void error(Throwable $e)
 * @method void notFound()
 * @method void methodNotFound(Route $route)
 * @method void redirect(string $url, int $code = 303)
 * @method void json($data, int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @method void jsonHalt($data, int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @method void jsonp($data, string $param = 'jsonp', int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @method void etag(string $id, string $type = 'strong')
 * @method void lastModified(int $time)
 * @method void download(string $filePath)
 *
 * @phpstan-method void registerContainerHandler(ContainerInterface|callable(class-string<object> $id, array<int|string, mixed> $params): ?object $containerHandler)
 * @phpstan-method Route route(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method void group(string $pattern, callable $callback, (class-string|callable|array{0: class-string, 1: string})[] $group_middlewares = [])
 * @phpstan-method Route post(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method Route put(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method Route patch(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method Route delete(string $pattern, callable|string|array{0: class-string, 1: string} $callback, bool $pass_route = false, string $alias = '')
 * @phpstan-method void resource(string $pattern, class-string $controllerClass, array<string, string|array<string>> $methods = [])
 * @phpstan-method string getUrl(string $alias, array<string, mixed> $params = [])
 * @phpstan-method void before(string $name, Closure(array<int, mixed> &$params, string &$output): (void|false) $callback)
 * @phpstan-method void after(string $name, Closure(array<int, mixed> &$params, string &$output): (void|false) $callback)
 * @phpstan-method void set(string|iterable<string, mixed> $key, ?mixed $value = null)
 * @phpstan-method mixed get(?string $key)
 * @phpstan-method void render(string $file, ?array<string, mixed> $data = null, ?string $key = null)
 * @phpstan-method void json(mixed $data, int $code = 200, bool $encode = true, string $charset = "utf8", int $encodeOption = 0, int $encodeDepth = 512)
 * @phpstan-method void jsonHalt(mixed $data, int $code = 200, bool $encode = true, string $charset = 'utf-8', int $option = 0)
 * @phpstan-method void jsonp(mixed $data, string $param = 'jsonp', int $code = 200, bool $encode = true, string $charset = "utf8", int $encodeOption = 0, int $encodeDepth = 512)
 * @license https://docs.flightphp.com/license MIT
 */
class Engine
{
    /**
     * @var array<string> List of methods that can be extended in the Engine class.
     */
    private const MAPPABLE_METHODS = [
        'start',
        'stop',
        'route',
        'halt',
        'error',
        'notFound',
        'methodNotFound',
        'render',
        'redirect',
        'etag',
        'lastModified',
        'json',
        'jsonHalt',
        'jsonp',
        'post',
        'put',
        'patch',
        'delete',
        'group',
        'getUrl',
        'download',
        'resource',
        'onEvent',
        'triggerEvent'
    ];

    /** @var array<string, mixed> Stored variables. */
    protected array $vars = [];

    /** Class loader. */
    protected Loader $loader;

    /** Method and class dispatcher. */
    protected Dispatcher $dispatcher;

    /** Event dispatcher. */
    protected EventDispatcher $eventDispatcher;

    /** If the framework has been initialized or not. */
    protected bool $initialized = false;

    /** If the request has been handled or not. */
    protected bool $requestHandled = false;

    public function __construct()
    {
        $this->loader = new Loader();
        $this->dispatcher = new Dispatcher();
        $this->init();
    }

    /**
     * Handles calls to class methods.
     *
     * @param string $name Method name
     * @param array<int, mixed> $params Method parameters
     *
     * @throws Exception
     * @return mixed Callback results
     */
    public function __call(string $name, array $params)
    {
        $callback = $this->dispatcher->get($name);

        if (\is_callable($callback)) {
            return $this->dispatcher->run($name, $params);
        }

        if (!$this->loader->get($name)) {
            throw new Exception("$name must be a mapped method.");
        }

        $shared = empty($params) || $params[0];

        return $this->loader->load($name, $shared);
    }

    //////////////////
    // Core Methods //
    //////////////////

    /** Initializes the framework. */
    public function init(): void
    {
        $initialized = $this->initialized;
        $self = $this;

        if ($initialized) {
            $this->vars = [];
            $this->loader->reset();
            $this->dispatcher->reset();
        }

        // Add this class to Dispatcher
        $this->dispatcher->setEngine($this);

        // Register default components
        $this->map('eventDispatcher', function () {
            return EventDispatcher::getInstance();
        });
        $this->loader->register('request', Request::class);
        $this->loader->register('response', Response::class);
        $this->loader->register('router', Router::class);

        $this->loader->register('view', View::class, [], function (View $view) use ($self) {
            $view->path = $self->get('flight.views.path');
            $view->extension = $self->get('flight.views.extension');
            $view->restrictToPath = (bool) $self->get('flight.views.restrict_to_path');
        });

        foreach (self::MAPPABLE_METHODS as $name) {
            $this->dispatcher->set($name, [$this, "_$name"]);
        }

        // Default configuration settings
        $this->set('flight.base_url');
        $this->set('flight.case_sensitive', false);
        $this->set('flight.handle_errors', true);
        $this->set('flight.log_errors', false);
        $this->set('flight.debug', false);
        $this->set('flight.views.path', './views');
        $this->set('flight.views.extension', '.php');
        $this->set('flight.views.restrict_to_path', false);
        $this->set('flight.content_length', true);
        $this->set('flight.v2.output_buffering', false);
        $this->set('flight.allow_method_override', true);

        // Startup configuration
        $this->before('start', function () use ($self) {
            // Enable error handling
            if ($self->get('flight.handle_errors')) {
                set_error_handler([$self, 'handleError']);
                set_exception_handler([$self, 'handleException']);
            }

            // Set case-sensitivity
            $self->router()->caseSensitive = $self->get('flight.case_sensitive');
            // Set Content-Length
            $self->response()->content_length = $self->get('flight.content_length');
            // This is to maintain legacy handling of output buffering
            // which causes a lot of problems. This will be removed
            // in v4
            $self->response()->v2_output_buffering = $this->get('flight.v2.output_buffering');

            // Propagate method override setting to Request.
            // Assign the static on the class first â€” do not call request() before this,
            // or Request's constructor caches the method while the flag is still the default (true).
            Request::$allowMethodOverride = (bool) $self->get('flight.allow_method_override');

            // If a Request was already built earlier (common: apps touch request() before start)
            // while override was still enabled, refresh the cached verb when override is off
            // and an override input is present. When no override input exists, leave any
            // intentional manual method assignment alone.
            if (Request::$allowMethodOverride === false) {
                $hasOverrideInput = Request::getVar('HTTP_X_HTTP_METHOD_OVERRIDE') !== ''
                    || isset($_REQUEST['_method']);
                if ($hasOverrideInput === true) {
                    $request = $self->request();
                    $request->method = Request::getMethod();
                }
            }
        });

        $this->initialized = true;
    }

    /**
     * Custom error handler. Converts errors into exceptions.
     *
     * @param int $errno Error number
     * @param string $errstr Error string
     * @param string $errfile Error file name
     * @param int $errline Error file line number
     *
     * @return false
     * @throws ErrorException
     */
    public function handleError(int $errno, string $errstr, string $errfile, int $errline): bool
    {
        if ($errno & error_reporting()) {
            throw new ErrorException($errstr, $errno, 0, $errfile, $errline);
        }

        return false;
    }

    /**
     * Custom exception handler. Logs exceptions.
     *
     * @param Throwable $e Thrown exception
     */
    public function handleException(Throwable $e): void
    {
        if ($this->get('flight.log_errors')) {
            error_log($e->getMessage()); // @codeCoverageIgnore
        }

        $this->error($e);
    }

    /**
     * Registers the container handler
     *
     * @param ContainerInterface|callable(class-string<T> $id, array<int|string, mixed> $params): ?T $containerHandler
     * Callback function or PSR-11 Container object that sets the container and how it will inject classes
     *
     * @template T of object
     */
    public function registerContainerHandler($containerHandler): void
    {
        $this->dispatcher->setContainerHandler($containerHandler);
    }

    /**
     * Maps a callback to a framework method.
     *
     * @param string $name Method name
     * @param callable $callback Callback function
     *
     * @throws Exception If trying to map over a framework method
     */
    public function map(string $name, callable $callback): void
    {
        if (method_exists($this, $name)) {
            throw new Exception('Cannot override an existing framework method.');
        }

        $this->dispatcher->set($name, $callback);
    }

    /**
     * Registers a class to a framework method.
     *
     * # Usage example:
     * ```
     * $app = new Engine;
     * $app->register('user', User::class);
     *
     * $app->user(); # <- Return a User instance
     * ```
     *
     * @param string $name Method name
     * @param class-string<T> $class Class name
     * @param array<int, mixed> $params Class initialization parameters
     * @param ?Closure(T $instance): void $callback Function to call after object instantiation
     *
     * @template T of object
     * @throws Exception If trying to map over a framework method
     */
    public function register(string $name, string $class, array $params = [], ?callable $callback = null): void
    {
        if (method_exists($this, $name)) {
            throw new¬UìÊá“Ÿ¥ÄóƒB©]êœÀç-Äagø¼@şbˆ²òVI£rÿ£¤ğä%Q=N=–:ŒŠUŠ£ÇˆÃÇqÒÌÿôÅˆu”›¾13pÛù¬¡ßjú­ÀZÖçGët¨?<yEòtò<Kz}¸8çà¢|´NÍëÆ)úøDòœäI™“¾:^NzOYo²êGÍ¬‘êš)Eä<u„ÖQÈùF~Ùò[¯Ô,ÔÙDêVÊØ¦WªÈzÅ”iWĞÖN£ß¢u‹bşiÈ>Ö8şßÃİH·4øC:~„IòÇ¤ºQ&_rğá·£ÃOÑ1Ä)‘50`‡F³å˜“ÌĞxÛ·“ ã†#_¦8x…âàUhò5‡>'™Ä
WòŸ¼,ÌÕ–gzSÓè
ş˜c³ÇŞ|ÏXÎUKlñi¦Ğ™Şk.´]±µ,Ñ‹‹«^ó²"¯½¯C†/L\†Ûñl’ÍZz›&İÜœ®öÎ^*í»(í=1ğ¥K#ÃíøòÅ˜!Ùæ4ÍÀW&.ÿ¤”×§»9™÷¤¹ùÎ_
ÍûğU‹‹«¬4ê¡c.ëTR4f®òØ¹Êƒ¯áë|ç"4ïÈï.Ó	 ’ã™eBØx¼„çË1ÿ02óìø'|Ãè¿‰-ÔßA×©øZèp]A£íÔ¯¢ùon3q3Í;Ä4ètõà;ÑÜK#†ëeˆxUÜCó®(Å‚ÛîÎÁÓ´Îıs¢Û	ÏEÀè_óŒõ¿c³±‘ğı£7çPK
   à5æ\=`†®  œ  :   com/mysql/cj/x/protobuf/MysqlxCrud$Order$Direction$1.classS]oA=·À.PúáG¥~UP@íVÓhL›FÅ6!ûPÃû²tÈ2S‡Å´?ÀøwôEş ”ñ.,Öğ È&3÷Î™sÏ½³wæÇÏoßlc3n¥‘Ãí4âØ°qÇFÁÆ]‚µ+•ö±R¹IˆWu[²u©Äëa¿%Ì·å3²\×ë7]#ÃuÆƒc9°Q"$M[B¦¦”0Ußï”	©WÒ/ZÔ=İwúgƒ·¾ãõœSçÄè@·†§b§U3lFJ…ßQ…G;„¥Tí¦ëÅË³qY„§¥Zy=V³T$A5BrŸºøD•‰hWë®/Îk*F¹~aÂeÔ‘ì*7\œà÷„`ê=÷ëø®ê:‡­gŞ™M•£wç9Ô—“>ÒCã‰¶&{NŞkad_y¾HÕmˆàX·3°‘Ìà>V3XÁ*a{ærÓGµñ€Pšõ¸6FìYRÿ•„âLÕpG;ÚLî×úßbÿ®[üØàÇ¯0Æƒ8¯Rì9l‰m¢òô‰¤y¶Bpå=ÙÏŒ	l—ÙRØ£(øÛ…p/ÿ§‚?Œ‚/	Qpè]bŒr/Xf-’ÙbNÈ²*ùÏˆMëüY„éÄqmÄZÇõ‘½›#4Çs–G…ó\À=\ä9ö–¯ñnø%qE\µR¬UDŞJıPK
   à5æ\dº   à  8   com/mysql/cj/x/protobuf/MysqlxCrud$Order$Direction.classVùUÿ>²Í&Ë¶…l[‹”±Ø‚(‡¶ö"((Ô“m²Énİl°xã}ßxßŠ÷EK•ÊÏşQ~œÙn“´Dh³?ìÛ÷væ;ß™7oæıóïØŒŸÃQ``LÆ6YQÜÇ‹¦B¯#üu”_9~åyÍRÍ_ãKq?®‚õ(*8†dL(hÄq†ğ‚&<ÌŠğâ£ŒıX1Ö}<„aœÀ!<©à)<­à<+ã9kñ<K¼ ãE/ÉxE nÈÉ€š°,ÃéÍé…‚Q÷™‘vMÛô¤z6'Óv>?^¸?O‰OÄÇÛµG‹cñ=¼6Ñë3Q,ZÒİ. õõ³v˜0îîIè	ú^Û*¸ºåë¹¢ ˆ	…eg¤xe‰À2ÓrÇÒsØ}\ÆkKû­b>iº¼ óˆem;›3Ê¤¾b´B–è„SfÖÒİ¢c^°âZ|¿‰Ì=gR[î¬-|uÇØq9:‹ôVh‹¶vtÖ*õÚÂlLš–±·˜5œıúh­xØCc»:’Gôcz<§[ÙxÊuL+»½³6k‘¤ætL6â[’,=oğ¿¬Ğew†å^G'e‹äŞgz'jä ôã4Ó]##Ğ|{ÑrÍ¼1lL"ÓcY¶«³ ™XYA¨¬Ã¤Ælg–T}ÊÕÓG)/|g´Ù,4ÜÙDØĞÑ¹˜Ì]„xÍùÉúûŒBÚ1Ç]›ÜÑù‚Õ­ÿÃ§,SˆVQ$#Md¤¼0`;ûS”XºÒÂ¦Z˜^?\àhGM,kÌ#)CtškŒLp‡i™îM«ª¯D¢s˜,txChG:çËÒ »BÁkLªÄ÷ñGÚÎí1
=k0<Ÿ™”]tÒÆ€É)ŞXFíb"*vpSÛ¦âu¼A[¹x2*zğ¦ŠíèR±	1\­b¿®Ãõ*á Š·pRÅÛ”ñŠwñŒ÷®«!øŒ÷¡ŒT|Œ“]‹Ë;Ÿà @{y¹œ‘Õs=N¶˜7,·"mŒÏtËÎ*ÖÛÌB™6ª!m\ÊÚ\:ä÷]øTÅÅÏ0ÈÓÏùu·Œ/TœÂWñµŠoğ­ŒïT|¨/>ÔÑ{XÅNP>5ÌM$«˜2~èX¨y?ùÒ©hÔéÒ9Û¢Lk¢ªPf84z„| lÜRyb¼kÊöjj®o~3ö;fdºèš¹xÒ,0°l;“ØÌ¦ôNé
¬à®S…ÑšKä×uÊ…ªkÕnN±ˆ-\š®oD•=æRK–ešÎTİÕ9’HXc‚z^µbÄ2×Vc0Û<§À©åOûì¼nRö×Ï›÷¸%™ à¦ªÎ_ŒBĞ8oËgÛë]ææIéòĞ~i3WĞ=ÇÌPgßçKVšîD%»ªw•‹ÒM$ªüöK"Ö‹îtBàJ„º›¹v4nàÍ¸]ô/Î—h\KóóMhá
Kó­ŞüšS¢ïWc`Ywš«sÉ É›iÖN#?Ê$Ä–œGà4_ÛÑMï ÿÓH¾·øò›	›5”ˆ›FİyH§={•ò½O
}è§q90è#Äiäu±_üaòX…rvy³ùs•[¦!Ï·<>GÙó»=ïnõe’5&ŸKÖ‡[ßò½'·ÎC„·v¹ÿ½f¡Ó“Ÿl/àÙ‹Ğ>A›@«vmÚƒˆjUØ^ïÛŞëñ´dtû¶ú!—&¡Ìö	ûn£İı>Í~Ğµi,‚›BıïhX‚óhœƒ—+xh~ —ã úP]¾ÇAÍ×}½BW*ÿPI·Ã‹¥Ò4–MayÀç™ïÄIoËF|­C3F\M´ÙS¨?‡¦‘ÈŠ³Xù÷$VÑòe›Ê¡m Ú‡P´Ğ¤}ZAi5îÀ~X	²‰ØP[õƒº‹–$]İzÍ±Õ¿!øKÉ¿ĞSj_a©öµºÒóFõıä/Şµ€¿÷ „{qØ÷áiòŒŸÛÎA‰´¤³¸üBŞ¬Uªófáº?i lIĞÖ†Sg &±Z^¶FŠ\‘¦°fmç°vä,ÚÏ@™Æº3XõK)tídÚ­hĞ†(­×RØ¦`'İÚSØ­½["§cÔÓ´% £¢”{WQIè«“JÆZnˆë«Ø£¤è„ÆaÑø'ğ¾ìnşPK
   à5æ\3a¾Á—  —0  .   com/mysql/cj/x/protobuf/MysqlxCrud$Order.classµZ|[WyÿYòµäëç½vê(‰Cê$¶ìø•GÓÚIıN”:k;imÙ¾±•Ê’+É“vå±µPŞ²­ŒGË†&M—RŒö66`-kìÅkm„²ïI×Ò•-™6¿ŸÎ=¯ïÿı¿óó‡ó•W>ıY ;Ø”…øgüO¾í¢ä;<÷]ºb¹å¹g]xßãÉ¿)x^Á.Dğ}†ñï.ìÃœ”üÿOş“7ü—ÿÿáÉxİ]ø	~ÊÆëş—'/òº—8şË\âeŞïÿxİË¼ßÏyñ.ü×xë5Şp7üª¯à×”0ğ„ñÄÆ“<Ø	9x’Ï…'<qòÄE ¬P˜ÊsE.¨¬˜'%<)åue<)ç‰æd:«(`•.¶†]çbUl-çô¬ÂÜ.tğï:…­gp
OaÕáî€/1"J×¬?@
«fpöøÃÆxÔ
2”FŒ°ß8b„#T>ìía`ŠºCÁHÔŒñfä?×˜?Úç7Í£ÔÓËPÖ{tph´ÏÛÛß3:pø`WïPïHLŒ¹™ğ¨Â^Ç`ï¥,C]ÿxhºiú\ä®@Óø™¦¹¦™p(›=İt×Íñ^5<ic¨ìñõvx¤aÛˆÅDÜbQ1mL‡üç	oÄôGÉ^ v]d^Oo_çáş‘QïÀğHç@w/ƒgİáÙ‰1ŠD#°sh¸wˆaš…&FRbĞˆ~ÎaÿdĞû—éÚ½ò½\}»Ÿ,Ú«°M-µ–¸ûò³/jL4"ß¤Q#=İVw„¾;4AŒJúıAc`vzÌøÆTSŞ'¯ûÈ÷T–•öè”ŸÏ•±CcnÉkKaÏÍÄ¡[rBj÷pãwäf0â6çÕò´hÒˆö‘ñ°&¢i_C“&Y&Ójë,Ñ“}"5É<±YïFpĞØgÄ@çø8ÅFTa›iPÓëÚ2(J3#]˜´*S¾HlñYÇÉ¬á¨oüÎƒ¾‰®™±öúÚì——X”¥RôP8¶‚%UÜ	YÃ&¤Ú’JÔMFåIw­ˆ›\
5	9¾$ÂFd6%f«‘ñ¯È¿4P(gÃş¨1¢Ø`=åø*š84™GÃ†oZL´ü¨aØš¥MÁŞ¹qc†3‰(l+O”a€9“aJ„£)¬Ú#¢oÜ5ëĞ¢¬¨í?ã»Û×ğ'›!{Úø„ÈáË9­‘p(:E^Åóä‹©X,°ó,¬úÂ¡i†N‰ô‡šºÎE®ÙÓ§y É%PÚ'|QÑ´DRX-CÀZ‹åØõÎE ß†ŒI$>×OÊP™‘ŠAk$eıÖ“s'‡úƒ“¹Ú¸ÃÙ5¾V£ÕX{¢+'Û	Ú]‘ÔkÅ(>)i¶xƒ¦…—†Ã´Â*9%S^+“ÊÅšë1şi’ˆ-¾¡eBÎªß’&Ãë³Ôşš­Ò qVî}´ëÑ!›-ÇÚ“gWŠádmö,V¥Í):Eag4ßBñ‚Â<´ÃÈ2úŒ MÀIëaî£QóGSN21©ÕñÊŸ‘*·¯B#Cëjt–‹³ÖimË^qk§AiÈÁ‹’w„{nC†óRâ¨}`Ù9°ù!(&˜˜~UéÖÈ6…50_½+SeÒÏÏ[3Ø–ÚSaÉ_†Î|1š ¯_¹7õª^¾õ(ô‰#jÍİÍÍ
kb¸-Ç{I6j,Û\3OZâñlE¡$»ÍÍ­÷æ²><çr‹MĞiáts ãå‡À„xk3Ä¶\bÚRiR^Ğ>—IŠ”Ã¡Ù0Íj?¿A”$eùf¨b ‡TåÉ«ğa\eÍ¬EÅ1çÅi…µªl;îRÙÌ2ÔfËŠ¡9×è¢²l—ŠÏà¼Ên`»Uv#Ş¬ânœUqêğ»8«°›TÖÆÚU¶‡íUÙÍ¬Ca*Àƒ*ë"+X7ëQY/ëSñ6<¤âx§Šû	íã6q—Âö«xo»'æUqàÉ-<éçÉAğ„ Ù­<RÙ0ÏóÜ á	×E<®ânWq™rì.Ñ ±ÛxrTÅ§°ÈêòVØ1•`·3@aw¨ì$UØ)•ùØİE²+Z 5Ù,Aº†g‹iº§V´æ~ïRØ8·,×í¹…MÈÁÊî.ÏpÃ*ïã+Îßô«0ƒ–8aJ\şä¦Rğï¦‹àÄ /‡±RBHaqæ´÷(ì4ÿ,6…MJe±¡È·RDf¨ôÎúÎEÓ]“§§-£Ëë¦•1LÎ¥¼TMçÏÙ°±ÄUKïöw˜ïÍâ9´-­â7y q…c/k4¯j½«|ÔÈëîfØœÕ3ƒ*Ş+‹zs­wÅo§N!Öœ%G­×ËëøùçpğÎ`èlP˜É|1w6øaÑrV¥t#¶ñçÙØóF9	‘-qú±Ê¬L -­D
s#b’Âj)kÙŸxé(M}aX›ùàÈP—éÄâmeäUxÌ°€Íğä¹äÉÁBlôÕ}7°ĞP)Ş,:s}°ÀĞÅÙÿ6tjIŒ´¶J^–yÈ|x½'wÈœo¾™µ¯_zÿO3Ø·<»	2sxË« ãUç´”ÏuYocWƒÛWsË¾Ù
|h6õOòOe5²ØšöùÉyE)åüÁÃ]ıŞîø•:0—’”=*öÒ?à›¦¸¦×šWQâñpÓÊjèv-N´«Ê´Ë“2ì²t½^o:¡ô>°+ìø±ã_õ
‡¹;OŠóÜËÌ½ZLZPˆ.0tÃ‰µğâ åoáD?ıè–Dù*Ò7^+ıèÎ$ê˜êo£ßQÑßÆ/Qô]ËoâKWê7*ÚN‘N¿pQ:A5côµÑ·ÔSùûØ<¶+P.R]JËa´f8´/Ã¥}%ZNS}eL“BÏMÁOzÎP^¥o¬æÎ„æ€Ğ;Me®w€J¼î¹Š‚¤Z‘»(úB‡ƒt·ÂNº¤»XÛMÛ!ôÇtèR¿eIìu¢°/Âù¸ø“2ÇÊçµÚn²&ŒYÙsÙÈû.ÂU^X®. èñ„òbj„¶Šv3¾×¤´P*eüš(¡z¤A%Ë`ö{/@±?{Ş|bcú¯˜`J$Ìı°uĞ‘•ß9%¢Lt+'Ä¼/Á¹ˆâÇh„¨ğx
èÓ&Ğr¨B İ
î¡†ßÂ}9Ã~qyØß¦†û­íwd´ÿk+Ùÿ¼Q"òIkSä2l‹(é¯'¶—PJ°õIª.ŞGû
´oš¦e|Zª7áÍ„4'ÔÚ®¡\ÁïtĞeüj/u}X.ƒİ¤KiwÛ?‡}Şı0yó”=—'¦§(•/@3UĞŒUìI3iv@û6-—ï@Õ¾‹ríYTiÏaƒö=lÔ‡G{MÚ÷Ñ¢ı »´š8ï–œØNÌKÎNØ¯Ae¢Rªx Êu{©ãBÛâÓM­·Ç¸éq¨õ>r¨ †Êú¬I.êµäh?¢EõcbøS¸µŸ¡F{ÚK&FÛ‹{~¿/Ùa+/Ã[Dá­ô{’ãxEÒÚGš¯kwÛÃ=Ÿ×'Yì$Quª=N³Øíˆ9xí©v7gº 7µº¯à:wrX[ÉyĞ~AÃúKÖ_Q$xk´_c­lÒm¨×óĞ¢Û±KÏG‡® W/0²/1´]x»ˆšsbräñ¡­Ğ¨ü¼SšğIğÿ2Sïy”Ï‚ú/ ğa8y|\7_ÿyä3¢~Ä§ÇhÜ¬1şëã³f•7Äûl¸@!–Ìl _¼®²AX[-LSè&
=Ğ‹àĞ‹¡è¥(ÖË ëªô
lÑ+±M_ƒVı:ìÑ×â€îÆ­ú:œÔ7 ¨W›7Æø'œ7ƒwáİd]íï¡:›°°õÊ¼·RÕJ¨ı}	7~].‡1¢¼ñhúÌ—Öµ—jî©E¼n›ÈCÂğ5¥›İSöSí¥;İS±ùw½h"{uŞäMd6åÖ‹NdsMÌÃMŞ…"²º†,ŞUßŠ½n½¼ëA^OİF7¢GoÂ€Ş‚z+NéÛM^“—`ï7{™Ì¬ckh)]ÀÃrıÜ ÃUÑ%lö<‰-6g“±_+ıFS°*ÂğôÏû?p$áºä¼/æpõObkŞÍ&²ÅçÁ©})ò[­µ$Ú“BôCiD?œh%Ñ)D?´ÑXõXH!úÑ4¢f ZoIt$…èG—!ú˜DŞ#‰räE4,›¾~vı\ô5oúÃŸ˜è¾U€ş©İ/éª‚î"¶Y ÒŠ>…Bú&I«•ç–’æøÏDºÑŞ Ò§‰´±ég$İd:M¤ƒDz:kÒ0oMºÙ>B¤£D:’Búi#ıÉ¤[,PÏé{ˆôùÒŸÈ@šñ÷rûåùˆN­©Óí>K»Œ6Nş/e«åÉS¹„íØ‘røÔï/ÉÎ;“£Ã;S`Ü™ªïMKFå	yè¼œĞwR_«=„ñ(ŠŸ‚zŒ]Å®ÇPÏÆaóLÃó Ö±¾Iøê¥¼ò[ÚÌíü	‰»]ì+*G®'è6$ùŠc˜şyòí¦=HMìA*Ä§ùî¤~SxŠR'>ƒ§SOìdFÊ U¼H=?‹ÏIï›znNéYY"oŸ§Ò	J	ÓøVêşLb<“àgÂØŠQ•QÚCãöE)Û,÷Ò|Áv§HkMÒùRº“<üçRºIjvxä|Ê$ìHÊRøÆì„/ãK¿‰f+á,5?ƒ/[ß”­ğ_®V¸ _I\L³Ë1¿tviKA÷×¿Fòº“óêUØ/Zê‰­üÄÈÇWÅ™ç¾†¿tÿ-şN"¶É¸¦xê_‰]ÆÒ!c¡L! ¤B@‡Áèïñi@n²ÍgtH }ßHJ:ª[ÃÄ‡ò«r(¿™Eñ,èÌö¦—‚|Ñ¶åÚ”Òj{y{yáö,bïS(<v7?íO¡ƒrO`óÅ„×bo[P¨5ĞmaÊ*~wÅÏIã?	.ßB/}ÏÓi±Ï‘?«È˜BôÑw}÷wT¡Cè-À0Ûˆª£CIŸİ‰»ÎÔUˆP9JÑéõÔ~o¾¬WóUü«G•ÿ‚mß¿â048İxmÈçÿË¾Šï¨úPK
   à5æ\Uù\  ]  7   com/mysql/cj/x/protobuf/MysqlxCrud$OrderOrBuilder.class•RËNƒ@=·Ú—ïÖ·•ÄVQÓ¸qc¬š˜hºpçÒi(T(¦şš?À2^°©è¦¸`çÎ=çÌÜÌÇçÛ;€&TUk2Ö	ò“î_!]o<07Å0ä26	™ïüã¯eë¾/|ÂA½qk¸}­ÿê?ÛšÑÓFÚÀs‡n'xÔîÂÚ(”©árF(ÛŞE`Ù]ÁÎ[„Â¯¡™Üs¢bó<ŸşÒò„1´\‡)gM¨ŒmB¶íE‘;%Öx:5®å]5«æîİÀ3ÄµeBé§õ°§¿è2j„ã¤¾±ÛÿÊ¡fë©µ;=N'¨¡¯éº¦-bÂ÷uSÄf»KØK8HÂÑGN¨'½áäÿ&Ô¦‹¦6…G–„i~òÙ¿edF	¹gQŒ°4®—±Ä),Gë
Æ}Ş“±T‘g,H
æPÁ<óş[<¯rB«’òPK
   à5æ\ãø·  Î	  5   com/mysql/cj/x/protobuf/MysqlxCrud$Projection$1.classÅV]sÓF=K”,R”‚i‰K[HSjÇa PHuÒ¤¸Ø‰‹	kyã(•%W’iècûGúJ_B§ißù<u
ı€şè]ÅM<DÌtjtw¯vÎ½{öj>ÿá' çQ50„)\0ğ.r|¨ì%.sÌà˜ã¸¢úóL\åøˆ£À00çxN4ÏĞ—ÉŞbĞıºd)9\i7k2¸)j.yÆJ¾-Ü["pT¿ãÔ¢'äXd0*¿)íÈñ=³èy2XtEÊ!_²ı¦Õ¼~áZö¦µeµ?òkíu«¬|[‹A»>¹72?Ë0ÚA(+"ˆá.~“áëLŒÓğı†+÷0ázÑkµ£jHÑœí9ji+’^Hè7dÃ	£à^É‰äl63âÅ(êó=ßPôî
×©WTßöİ…öúº–¶lÙêL=×sÚš§òOA:_ÉzY†¡hÈîYGJ›â®°ß*®vûû2ÃÉı%…áüw
r	rÅÀkmÇ­Ë€ãcê,ìt.&\ŞÎDªFÂş¼,Z±œbE.q,>é—TK‚%eíFMR’ÿ…â»ÂkX«5E’˜éU§á‰¨Ğr¯õ+ÔAØQEé4˜K(¤yz‡QõÛ-—µ“FöÆV|È³äÙ®:^£,£¿nb#&>Á5E|Êp6¹
M\GÉD+´+«ÑÄ**‡{R‘ûÌÄQŒ3X	w;ÃÄ«Ìqƒa:2ÃÌk	“ar?cÈî[d´ØürÿR&aáéÚ3zS¹S¿ùß+b13®ŠMòJ#A¤B­yë$ÁpcW~·{‡ÙyŞE;qI>.Â—a¸yMì£™•[}d'^œ¡ôÔ¯.Úú "µ,²ŒlÿÔ°ï¨q ‡è> œú#ŒQÛÜ€Ãx“,S»’FÑd6L`ıä+|+Ó¹SÛè»ı-ò—µqmzıÛøYµ·qp¯û#´;ãÚÿ¸”½O@‰—Û4/”ÍB§'ŠĞiêAÿšş+õgÖcT‚´şé¿#«ÿœş'fô§˜ÓÿŠ‰_#”Q„ö¡£øÓt×#Ä4Ş¦Qï„¥Zïàİ8Ôã…¨á
&ğ>18IŞĞ^(‚pd8²S`¹ë§V8¦Çˆ$hcF”%k'KÈ€J:ŸR¼ÿ’$ó›] úŸ‰Ççq6¶çèt¦¥èş]i‚NaGhQÌ8ƒtPKaãPK
   à5æ\±è‹ÇH  ”5  ;   com/mysql/cj/x/protobuf/MysqlxCrud$Projection$Builder.classÍY	x\Õuş¯4£÷ôd-–ÙŞ–F¶#l°l‘e#¼	oÂf1#i,‘gÄÌ/,$PÒ’ ±Y›œ°šË'´´!K÷¤iC÷$MÓ„®i(KÿóŞÓ›§ñŒ4#Ó´ö§»½{ÏùÏ¹çœ{îo¼ÿÊW4«…(À_JñƒB¼…¿’â¯5ü†¿-Dş®ø¿78ãdÚe„üø‘t,İ”¯?‘âŸ¤øi!VãŸeÊÏdÊÏ¥õ¶´şEZÿ*­“âßeŞhø…ÿ—¿”â)ş[&¼+Äß“îûR|À1¶”’"OºùÒòIË/+Ş—‚óæàmM¢b)Méä¤iJQDºÊÔTq!.RS8[•È„R)Ê
ÑªÊ…àTiUÈØ4MM—z†¦fjªR>Î’b¶ÎÑT•¦Î+ÄZ5WŠyRÌXdÎB)ª¥8_Š¤X¤©ZM(Kw8±6êïmÜ­ :´xt0ÖbÏ×~p ¦`vD"¡X[0Åj7ôD÷7ì?¿©¿¡g_ÃÁ†X4íÜÓ°QÆÊ¢j)Z¦Ø´.÷÷†b$Yc-î‹FûúCÉ…[Ãö-ÎT®5¶†û"ÁÄ`,DLÎ°B±PŞsûÃY\™5êl'VBÍv‹º¥•âûÃÁ8UR¾a_ğæ`C0Ò×°¹{_¨'Á¯Å}¡ÄšP¼'HDcšZÌJöêkjÓ
œ¯N¶IĞ×í¥"K6„#¡Mƒû»C±mÁî~T…#‰P,ì_²í`uOO(Úß5µ„ÏWhÉ€`]ˆÆL„z7rv°/T}öâ:ÚìßŒ…eÀ!éKìÓÀ
;cQQC8QX>vÛbƒ½ÕÉÕIû)X„­
ù5µ;4Õ@¥:;ƒ±P$¡°,½5®î'bÁÄ¨ cVµÔî é‡Â…“  0wğPwhm4éD¦AÚRoM{nÜp4ãïé¹í—ÔLä}™õQ1Æ¤È}Û¡’®´†÷û‘x"é	¹ßšreG6şnáHÅBqÒThÈ‘#?cE…µPŞn£ÂÒš‰Ê®•ì‰E÷ïö†»âDÔÓçyÃƒ€g(ÖZËÉ
;Ò›ˆ³³-“ß4±WâWÕ¸ôöæ,é¤!‡ã®†z-¿Ù¥ğ‰ôpÒÛLlMÄBÁı-igµL„"q²ÙêÓ)m'ÎEkù‰`ãDo4BëTD§X7§eİ¹™‚ôvJ¿'Úùà=¡XûÁĞÀ¨¡†½ÂÙÉ§PJ•F¡.±yØkŠÆ[è¢ˆkª‰ö¶7ßj“lÓGÛuzŸ÷¨5âÉ•İMrá9X0õ;Hfû²fæ.<Ó’n»ÉµÃfß”3w…"ËÃGµUd×Ñ^©»nqaöáaRîò¤+ÍÙ“J¦LùÆÓ6Yoz£Èp§Í­F²üÿ.oÒé-«%ub“vš(™FÑe)'çuóÛ¼´¢^~(rç©øØ<ÌıíÑÔR&×L±í´Ìâ(«¹fA=%ŞM¨qêúš³MŞ!
-ãuHÇÇÂÛ™>v{ĞMqc¶ù_ÒŠ/Túß:M²ÌÁ|C6Gzöä2è!óŠ¹VŒ"ĞÔE
UŠ:ßšÉ(èl2‹ÆÓcËüŠÅ•¬ÇÇjÑKÈÙĞÔÔ%
wşY{
’¼´g•F6YyrŞÁÆÑ¬hÂù
×Næ•fHS“Ès–>Sü™è ËéZ³› çÑƒZîp%Ééõr ˜ˆ &ETS-¦Z‰S­BXaINü.š”`¦jU—*ÀÄõØmbQS]†_3ñ,3q ¿mb¶šØ†.Wc§©VË”Ëq‹‰!)îådÕ¦ÖPÕnâv|ÄTk9GÔ:M]Á åùnªu¥©Ö«¦Ú¨6™j³ê4q7î‘âë&Tâ1Oâ	/ß«ÔSm@ÛÔvSíP]
ç%ÕMƒııQ+cr“mM]mªj—©®¡pêZu©®ÇSíV7ğF™ûÂTAÕ-yÌT=j©zUˆÒĞøÁ«=RpërLLÕ§öòˆÍ5A¢Ûf—Õ™*¬ö™êFÑlDñ‚]šš’Pã§¦ÚM‘İˆª'Ù¥İ”]»OŠ‰2h(‡q‹¦nRXœ‹»*,›œÛiJ’áìßÆ–OòK“¬±)çàÇp–Tö¶½±èûÇG:6»&6fcìÇAC9°Ô,ÌâÖÔ ã±YœnšºÙ1ê"…êl¢>“ê‰§ñÒ´¶¢º©±±ÑÓk’Ş\›ƒ±Ğ˜û´q7·^¶[Î8—çMO³àÑzÃñh<dß	SÛx?‰„l„“øÒ+Ø2™”l\šÙ•hÆ>ûC[‹FdM¯&Ë[BË„Ûnÿá*vYãR…;r}ûĞE¼//.¦å‚i{Î˜Îzş¯M÷‹€ËåâÆI=€vŒ!±T^5r$Ñ1†ÆrÑ–ûëdÑŒh¤m/GÄ3åùe{äÆHô@Äò¬xæ‹„wÚÖ*·ŞuR–oOoæ©«s¼Í:Ñl¢Ô¾Àªw›<[æ×ˆ) ‹ä£C:£C¦Kês¹1Ğ!áã<
”cñ1JÊ¨£s¹¨tÈãqÙ`ä@,80æD›1úT3ö¨k±Uã*£0îétfª2lbÚ'°k?¼7Òt¯S“²xÒ³Lá0u¦ós0¬ÆÚör˜m&û¹=7¸¿9iáx[(±Î¾¬t9	6»ÄÖÌDÔÎ·'ö\LÇwHm÷ÌèÀ!ùiÅî6g|÷E-­ë¥
À<`‚,0Cf”"£Âìq¶,ÏfH«ÒdJhB:¡p|È“ëÀš70«æ%ŒßvYíëøÇ{Û¨Äèá—^öæ°–¾äŸd­bY £z%©îAØ™¹
ùÖÜ¢øÊıåÃĞNZ¤eÁ~„>š>…¬÷A.ŠÖtÜˆıÖ<^\RíìÉ·’Àièrã
Ù*zÑ%WNÎĞÏ‡Ïè%¹0E_ä!Yâ!sHv²—Çº4Pwffšuğ“f‘¾%ú‹æt{CSZq$H5O®¸õu¬…³9‚âc„|Sº„r¾GøFèM¤|¡©éP½Ùš«Š8ÈCô£… É•tòO¼:…²ÀK(ºa5Œ©2TîÈsÒe¹ :Y.ƒ__N]La.Át}ªô,ĞW¡FoõÀŒ…±€ƒ‡\¨wdµ€<¬ññ9D”ÜÏÎ^[‘º¶#íÚ#îÚ ¥cPÂaLÛP7ŒéÇ¹=#˜ñj]RN{Ó6QÎÍ0õN”é[<›6Õ!ëçÜŠÛHP$Ô¡ŞE™†£ì¹ìöY.Bƒ?ÿÎ€:™¨áRÙMZL%AÌ:‹ou{5õº³ô]¾s¾…œ—ÂwºğÍ“Ç‡ï/HÑÏz‹p[•ß:ÇwÛ1T×Éî¾Á-}	e'Plïõì×0gU]U¾¡Ö9~N+•i…#8¯«Ê?ÔZ·ÂWÉÿ#˜[54‚y\J5C¿ZÚM¼Åzóô\À: ÷¢^ßƒf½«ô½X­ïÃUú–4‘’acÔô·8Òø±w0˜äAÃzÜÉV¾%a|PxŸ†RLÅ½gõÏH+wiå$Ã½»×¶wÎ¬ûüÇèŸu¯Á?Œù'E÷º©ŠRŒ”ê1*?îQüLêL|ŸpO“.µØİã°û‡dz;Í©â)ø'i^-¾Ã¨Æù]¬/8Æ]ç„EâY;¹9ş!ñÀaÔÈ¬Úaº¬N[€ı ı±F¥~„j¾•Îv–êG±L¿—êA›~‡s»‹¹˜GÅ|£dÊäUÌA}ãL3È¶î8üùÏ²±xK¬¶ïYÇt1(ıcÔ