<?php

declare(strict_types=1);

use Carbon\CarbonInterval;
use FeloZ\HyperfHelper\LogFormatter;
use Hyperf\Collection\Arr;
use Hyperf\Context\ApplicationContext;
use Hyperf\Contract\ApplicationInterface;
use Hyperf\Contract\SessionInterface;
use Hyperf\Contract\ValidatorInterface;
use Hyperf\Database\Model\Model;
use Hyperf\HttpMessage\Cookie\Cookie;
use Hyperf\HttpMessage\Cookie\CookieJarInterface;
use Hyperf\HttpMessage\Stream\SwooleStream;
use Hyperf\HttpServer\Contract\RequestInterface;
use Hyperf\HttpServer\Contract\ResponseInterface;
use Hyperf\Logger\LoggerFactory;
use Hyperf\Stringable\Str;
use Hyperf\Support\Fluent;
use Hyperf\Validation\Contract\ValidatorFactoryInterface;
use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Http\Message\ResponseInterface as PsrResponseInterface;
use Psr\SimpleCache\CacheInterface;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

use function Hyperf\Collection\value;
use function Hyperf\Support\env;

if (! function_exists('error')) {
    function error(string $message, mixed ...$data): void
    {
        logger_write('error', $message, $data);
    }
}

if (! function_exists('error_bt')) {
    function error_bt(string $message, mixed ...$data): void
    {
        logger_write('error', $message, $data, true);
    }
}

if (! function_exists('warning')) {
    function warning(string $message, mixed ...$data): void
    {
        logger_write('warning', $message, $data);
    }
}

if (! function_exists('warning_bt')) {
    function warning_bt(string $message, mixed ...$data): void
    {
        logger_write('warning', $message, $data, true);
    }
}

if (! function_exists('info')) {
    function info(string $message, mixed ...$data): void
    {
        logger_write('info', $message, $data);
    }
}

if (! function_exists('info_bt')) {
    function info_bt(string $message, mixed ...$data): void
    {
        logger_write('info', $message, $data, true);
    }
}

if (! function_exists('debug')) {
    function debug(string $message, mixed ...$data): void
    {
        logger_write('debug', $message, $data);
    }
}

if (! function_exists('debug_bt')) {
    function debug_bt(string $message, mixed ...$data): void
    {
        logger_write('debug', $message, $data, true);
    }
}

if (! function_exists('logger_write')) {
    function logger_write(string $level, string $message, array $data, bool $backtrace = false): void
    {
        $container = ApplicationContext::getContainer();
        $logger = $container->get(LoggerFactory::class)->get('app');

        $context = LogFormatter::format($data);

        if ($backtrace || logger_backtrace_enabled()) {
            if ($caller = logger_caller_location()) {
                $context['backtrace'] = $caller;
            }
        }

        $logger->{$level}($message, $context);
    }
}

if (! function_exists('logger_backtrace_enabled')) {
    function logger_backtrace_enabled(): bool
    {
        return filter_var(env('LOG_BACKTRACE', false), FILTER_VALIDATE_BOOLEAN);
    }
}

if (! function_exists('logger_caller_location')) {
    function logger_caller_location(): ?string
    {
        foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $trace) {
            $file = $trace['file'] ?? null;

            if ($file === null || str_ends_with($file, '/src/helpers.php')) {
                continue;
            }

            return sprintf('%s:%s', $file, $trace['line'] ?? 0);
        }

        return null;
    }
}

if (! function_exists('command')) {
    /**
     * 在代码中调用 Hyperf 控制台命令
     *
     * @throws \TypeError
     * @throws \Exception
     */
    function command(string $name, array $arguments = []): int
    {
        $arguments['command'] = $name;
        $input = new ArrayInput($arguments);
        $output = new NullOutput();

        /** @var \Symfony\Component\Console\Application $application */
        $application = ApplicationContext::getContainer()->get(ApplicationInterface::class);
        $application->setAutoExit(false);

        return $application->run($input, $output);
    }
}

if (! function_exists('app')) {
    /**
     * 从容器获取/创建实例，无参时返回容器本身.
     *
     * @template TClass
     *
     * @param null|callable|class-string<TClass>|string $abstract
     *
     * @return ($abstract is callable ? Closure : ($abstract is null ? ContainerInterface : ($abstract is class-string<TClass> ? TClass : mixed)))
     */
    function app(null|string|callable $abstract = null, array $parameters = [])
    {
        if (is_callable($abstract)) {
            return Closure::fromCallable($abstract);
        }

        if (ApplicationContext::hasContainer()) {
            /** @var \Hyperf\Contract\ContainerInterface $container */
            $container = ApplicationContext::getContainer();

            if (is_null($abstract)) {
                return $container;
            }

            if (count($parameters) == 0 && $container->has($abstract)) {
                return $container->get($abstract);
            }

            return $container->make($abstract, $parameters);
        }

        if (is_null($abstract)) {
            throw new InvalidArgumentException('Invalid argument $abstract');
        }

        return new $abstract(...array_values($parameters));
    }
}

if (! function_exists('base_path')) {
    /**
     * Get the path to the base of the install.
     */
    function base_path(string $path = ''): string
    {
        return BASE_PATH . ($path ? '/' . $path : $path);
    }
}

if (! function_exists('blank')) {
    /**
     * Determine if the given value is "blank".
     *
     * @param mixed $value
     */
    function blank($value): bool
    {
        return match (true) {
            is_null($value) => true,
            is_string($value) => trim($value) === '',
            is_numeric($value) || is_bool($value) => false,
            $value instanceof Model => false,
            $value instanceof Countable => count($value) === 0,
            $value instanceof Stringable => trim((string) $value) === '',
            default => empty($value)
        };
    }
}

if (! function_exists('cache')) {
    /**
     * Get / set the specified cache value.
     *
     * If an array is passed, we'll assume you want to put to the cache.
     *
     * @return ($arguments is empty ? CacheInterface : mixed)
     * @throws Exception
     */
    function cache(...$arguments)
    {
        $cache = app(CacheInterface::class);

        if (empty($arguments)) {
            return $cache;
        }

        if (is_string($arguments[0])) {
            return $cache->get(...$arguments);
        }

        if (! is_array($arguments[0])) {
            throw new Exception(
                'When setting a value in the cache, you must pass an array of key / value pairs.'
            );
        }

        return $cache->set(key($arguments[0]), reset($arguments[0]), $arguments[1] ?? null);
    }
}

if (! function_exists('cookie')) {
    /**
     * Create a new cookie instance.
     *
     * @return ($name is null ? CookieJarInterface : Cookie)
     */
    function cookie(?string $name = null, ?string $value = null, int $minutes = 0, ?string $path = null, ?string $domain = null, bool $secure = false, bool $httpOnly = true, bool $raw = false, ?string $sameSite = null)
    {
        if (is_null($name)) {
            return app(CookieJarInterface::class);
        }

        $time = $minutes === 0 ? 0 : time() + $minutes * 60;

        return new Cookie($name, $value ?? '', $time, $path ?? '/', $domain ?? '', $secure, $httpOnly, $raw, $sameSite);
    }
}

if (! function_exists('class_namespace')) {
    /**
     * Get the class "namespace" of the given object / class.
     *
     * @param object|string $class
     */
    function class_namespace($class): string
    {
        $class = is_object($class) ? get_class($class) : $class;

        return Str::classNamespace($class);
    }
}

if (! function_exists('event')) {
    /**
     * Dispatch an event and call the listeners.
     *
     * @template TValue of object
     *
     * @param TValue $event
     *
     * @return TValue
     */
    function event(object $event)
    {
        return app(EventDispatcherInterface::class)->dispatch($event);
    }
}

if (! function_exists('filled')) {
    /**
     * Determine if a value is "filled".
     *
     * @param mixed $value
     */
    function filled($value): bool
    {
        return ! blank($value);
    }
}

if (! function_exists('key_filled')) {
    /**
     * 判断数组中指定 key 是否存在且值不为空.
     * 比 isset 更严格：key 不存在、值为 null、空字符串、空数组等均返回 false.
     * 支持点号访问嵌套 key，如 key_filled($data, 'user.name').
     */
    function key_filled(array $array, string|int $key): bool
    {
        if (! Arr::has($array, $key)) {
            return false;
        }

        return filled(Arr::get($array, $key));
    }
}

if (! function_exists('is_local')) {
    /**
     * 是否为非生产环境（dev、local、test、testing）.
     */
    function is_local(): bool
    {
        return in_array(app_env(), ['dev', 'local', 'test', 'testing'], true);
    }
}

if (! function_exists('is_pro')) {
    /**
     * 是否为生产环境（prod、production）.
     */
    function is_pro(): bool
    {
        return in_array(app_env(), ['prod', 'production'], true);
    }
}

if (! function_exists('app_env')) {
    /**
     * 获取当前 APP_ENV 配置值.
     */
    function app_env(): string
    {
        return (string) env('APP_ENV', 'dev');
    }
}

if (! function_exists('fluent')) {
    /**
     * Create an Fluent object from the given value.
     *
     * @param object|array $value
     */
    function fluent($value): Fluent
    {
        return new Fluent($value);
    }
}

if (! function_exists('get_client_ip')) {
    /**
     * Get client IP.
     */
    function get_client_ip(): string
    {
        /** @var RequestInterface $request */
        $request = app(RequestInterface::class);

        return $request->getHeaderLine('x-real-ip') ?: $request->server('remote_addr');
    }
}

if (! function_exists('literal')) {
    /**
     * Return a new literal or anonymous object using named arguments.
     *
     * @return stdClass
     */
    function literal(...$arguments)
    {
        if (count($arguments) === 1 && array_is_list($arguments)) {
            return $arguments[0];
        }

        return (object) $arguments;
    }
}

if (! function_exists('microseconds')) {
    /**
     * Get the current date / time plus the given number of microseconds.
     */
    function microseconds(int $microseconds): CarbonInterval
    {
        return CarbonInterval::microseconds($microseconds);
    }
}

if (! function_exists('months')) {
    /**
     * Get the current date / time plus the given number of months.
     */
    function months(int $months): CarbonInterval
    {
        return CarbonInterval::months($months);
    }
}

if (! function_exists('milliseconds')) {
    /**
     * Get the current date / time plus the given number of milliseconds.
     */
    function milliseconds(int $milliseconds): CarbonInterval
    {
        return CarbonInterval::milliseconds($milliseconds);
    }
}

if (! function_exists('object_get')) {
    /**
     * Get an item from an object using "dot" notation.
     *
     * @template TValue of object
     *
     * @param TValue $object
     * @param null|string $key
     * @param mixed $default
     * @return ($key is empty ? TValue : mixed)
     */
    function object_get($object, $key = '', $default = null)
    {
        if (is_null($key) || trim($key) == '') {
            return $object;
        }

        foreach (explode('.', $key) as $segment) {
            if (! is_object($object) || ! isset($object->{$segment})) {
                return value($default);
            }

            $object = $object->{$segment};
        }

        return $object;
    }
}

if (! function_exists('preg_replace_array')) {
    /**
     * Replace a given pattern with each value in the array in sequentially.
     */
    function preg_replace_array(string $pattern, array $replacements, string $subject): string
    {
        return preg_replace_callback($pattern, function () use (&$replacements) {
            return array_shift($replacements);
        }, $subject);
    }
}

if (! function_exists('resolve')) {
    /**
     * Resolve a service from the container.
     *
     * @template TClass
     *
     * @param callable|class-string<TClass>|string $abstract
     *
     * @return ($abstract is callable ? Closure : ($abstract is class-string<TClass> ? TClass : mixed))
     */
    function resolve(string|callable $abstract, array $parameters = [])
    {
        if (is_callable($abstract)) {
            return Closure::fromCallable($abstract);
        }

        return app($abstract, $parameters);
    }
}

if (! function_exists('request')) {
    /**
     * Get an instance of the current request or an input item from the request.
     *
     * @param null|array|string $key
     * @param mixed $default
     * @return ($key is null ? RequestInterface : ($key is array ? array : mixed))
     */
    function request($key = null, $default = null)
    {
        $request = app(RequestInterface::class);

        if (is_null($key)) {
            return $request;
        }

        if (is_array($key)) {
            return $request->inputs($key, value($default));
        }

        return $request->input($key, value($default));
    }
}

if (! function_exists('response')) {
    /**
     * Return a new response from the application.
     *
     * @param null|array|string $content
     * @param int $status
     * @return PsrResponseInterface|ResponseInterface
     */
    function response($content = '', $status = 200, array $headers = [])
    {
        /** @var PsrResponseInterface|ResponseInterface $response */
        $response = app(ResponseInterface::class);

        if (func_num_args() === 0) {
            return $response;
        }

        if (is_array($content)) {
            $response = $response->withAddedHeader('Content-Type', 'application/json');
            $content = json_encode($content);
        }

        $response = $response
            ->withBody(new SwooleStream((string) $content))
            ->withStatus($status);

        foreach ($headers as $name => $value) {
            $response = $response->withAddedHeader($name, $value);
        }

        return $response;
    }
}

if (! function_exists('rescue')) {
    /**
     * Catch a potential exception and return a default value.
     *
     * @template TValue
     * @template TFallback
     *
     * @param (callable(): TValue) $callback
     * @param (callable(Throwable): TFallback)|TFallback $rescue
     * @param null|(Closure(Throwable): void) $exceptionHandler
     * @return TValue|TFallback
     */
    function rescue(callable $callback, mixed $rescue = null, ?Closure $exceptionHandler = null)
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            if ($exceptionHandler) {
                $exceptionHandler($e);
            }

            return value($rescue, $e);
        }
    }
}

if (! function_exists('session')) {
    /**
     * Get / set the specified session value.
     *
     * If an array is passed as the key, we will assume you want to set an array of values.
     *
     * @param null|array|string $key
     * @param mixed $default
     * @return ($key is null ? SessionInterface : ($key is array ? void : mixed))
     */
    function session($key = null, $default = null)
    {
        $session = app(SessionInterface::class);

        if (is_null($key)) {
            return $session;
        }

        if (is_array($key)) {
            $session->put($key);

            return;
        }

        return $session->get($key, $default);
    }
}

if (! function_exists('throw_if')) {
    /**
     * Throw the given exception if the given condition is true.
     *
     * @template TValue
     * @template TException of \Throwable
     *
     * @param TValue $condition
     * @param TException|class-string<TException>|string $exception
     * @param mixed ...$parameters
     * @return TValue
     *
     * @throws TException
     */
    function throw_if($condition, $exception, ...$parameters)
    {
        if ($condition) {
            if (is_string($exception) && class_exists($exception)) {
                $exception = new $exception(...$parameters);
            }

            throw is_string($exception) ? new RuntimeException($exception) : $exception;
        }

        return $condition;
    }
}

if (! function_exists('throw_unless')) {
    /**
     * Throw the given exception unless the given condition is true.
     *
     * @template TValue
     * @template TException of \Throwable
     *
     * @param TValue $condition
     * @param TException|class-string<TException>|string $exception
     * @param mixed ...$parameters
     * @return TValue
     *
     * @throws TException
     */
    function throw_unless($condition, $exception, ...$parameters)
    {
        if (! $condition) {
            if (is_string($exception) && class_exists($exception)) {
                $exception = new $exception(...$parameters);
            }

            throw is_string($exception) ? new RuntimeException($exception) : $exception;
        }

        return $condition;
    }
}

if (! function_exists('transform')) {
    /**
     * Transform the given value if it is present.
     *
     * @template TValue
     * @template TReturn
     * @template TDefault
     *
     * @param TValue $value
     * @param (callable(TValue): TReturn) $callback
     * @param TDefault|(callable(TValue): TDefault) $default
     * @return ($value is empty ? TDefault : TReturn)
     */
    function transform($value, callable $callback, $default = null)
    {
        if (filled($value)) {
            return $callback($value);
        }

        if (is_callable($default)) {
            return $default($value);
        }

        return $default;
    }
}

if (! function_exists('validator')) {
    /**
     * Create a new Validator instance.
     *
     * @return ValidatorFactoryInterface|ValidatorInterface
     */
    function validator(array $data = [], array $rules = [], array $messages = [], array $customAttributes = [])
    {
        $factory = app(ValidatorFactoryInterface::class);

        if (func_num_args() === 0) {
            return $factory;
        }

        return $factory->make($data, $rules, $messages, $customAttributes);
    }
}

if (! function_exists('weeks')) {
    /**
     * Get the current date / time plus the given number of weeks.
     */
    function weeks(int $weeks): CarbonInterval
    {
        return CarbonInterval::weeks($weeks);
    }
}

if (! function_exists('when')) {
    /**
     * @param mixed $expr
     * @param mixed $value
     * @param mixed $default
     * @return mixed
     */
    function when($expr, $value = null, $default = null)
    {
        $result = value($expr) ? $value : $default;

        return $result instanceof Closure ? $result($expr) : $result;
    }
}
