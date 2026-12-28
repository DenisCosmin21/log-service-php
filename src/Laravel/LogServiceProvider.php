<?php

declare(strict_types=1);

namespace Deniscosmin21\LogServicePhp\Laravel;

use DateTimeImmutable;
use Deniscosmin21\LogServicePhp\Facades\LogData;
use Deniscosmin21\LogServicePhp\Services\FileService;
use ErrorException;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Log\Logger as IlluminateLogger;
use Illuminate\Support\ServiceProvider;
use Monolog\Handler\AbstractHandler;
use Monolog\Handler\BufferHandler;
use Monolog\Handler\FallbackGroupHandler;
use Monolog\Handler\FilterHandler;
use Monolog\Handler\FingersCrossedHandler;
use Monolog\Handler\GroupHandler;
use Monolog\Handler\HandlerInterface;
use Monolog\Handler\HandlerWrapper;
use Monolog\Handler\NoopHandler;
use Monolog\Handler\NullHandler;
use Monolog\Handler\StreamHandler;
use Monolog\Logger as MonologLogger;
use Monolog\LogRecord;
use ReflectionObject;
use Throwable;

final class LogServiceProvider extends ServiceProvider
{
    private bool $isHandling = false;

    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../../config/log-service.php', 'log-service');
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/../../config/log-service.php' => function_exists('config_path')
                ? config_path('log-service.php')
                : $this->app->basePath('config/log-service.php'),
        ], 'log-service-config');

        $config = function_exists('config')
            ? config('log-service', [])
            : $this->app->make('config')->get('log-service', []);

        FileService::setEnv(is_array($config) ? $config : []);

        $this->app['events']->listen(MessageLogged::class, function (MessageLogged $event): void {
            if ($this->isHandling) {
                return;
            }

            $type = match (strtolower($event->level)) {
                'info'      => 'info',
                'warning'   => 'warning',
                'error',
                'critical',
                'alert',
                'emergency' => 'error',
                default     => null,
            };

            if ($type === null) {
                return;
            }

            $this->isHandling = true;

            try {
                if (!$this->shouldCapture($event)) {
                    return;
                }

                LogData::details($type, $event->message)
                    ->location($this->resolveLocation($event));
            } catch (Throwable $exception) {
                // Ignore any exceptions thrown while logging to avoid infinite loops
            } finally {
                $this->isHandling = false;
            }
        });
    }

    private function shouldCapture(MessageLogged $event): bool
    {
        if (
            isset($event->context['exception'])
            && $event->context['exception'] instanceof ErrorException
            && in_array($event->context['exception']->getSeverity(), [E_DEPRECATED, E_USER_DEPRECATED], true)
        ) {
            return false;
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_PROVIDE_OBJECT | DEBUG_BACKTRACE_IGNORE_ARGS);
        $illuminateLogger = null;

        foreach ($trace as $frame) {
            $class = $frame['class'] ?? '';
            $function = $frame['function'] ?? '';

            if (
                $class === 'Illuminate\\Foundation\\Bootstrap\\HandleExceptions'
                && in_array($function, ['handleDeprecationError', 'handleDeprecation'], true)
            ) {
                return false;
            }

            if ($illuminateLogger === null && ($frame['object'] ?? null) instanceof IlluminateLogger) {
                $illuminateLogger = $frame['object'];
            }
        }

        if ($illuminateLogger === null) {
            return true;
        }

        $logger = $illuminateLogger->getLogger();

        if (!$logger instanceof MonologLogger) {
            return false;
        }

        if (!class_exists(LogRecord::class)) {
            return true;
        }

        $record = new LogRecord(
            datetime: new DateTimeImmutable(),
            channel: $logger->getName(),
            level: MonologLogger::toMonologLevel(strtolower($event->level)),
            message: (string) $event->message,
            context: $event->context,
        );

        return $this->loggerWritesToFile($logger, $record);
    }

    private function loggerWritesToFile(MonologLogger $logger, LogRecord $record): bool
    {
        foreach ($logger->getHandlers() as $handler) {
            if (!$handler->isHandling($record)) {
                continue;
            }

            if ($this->handlerWritesToFile($handler, $record)) {
                return true;
            }

            if ($this->handlerStopsBubbling($handler)) {
                return false;
            }
        }

        return false;
    }

    private function handlerWritesToFile(HandlerInterface $handler, LogRecord $record): bool
    {
        if ($handler instanceof NullHandler || $handler instanceof NoopHandler) {
            return false;
        }

        if ($handler instanceof StreamHandler) {
            return $this->streamHandlerWritesToFile($handler);
        }

        if ($handler instanceof FallbackGroupHandler) {
            $children = $this->readProperty($handler, 'handlers', []);
            $first = is_array($children) ? reset($children) : false;

            return $first instanceof HandlerInterface
                && $first->isHandling($record)
                && $this->handlerWritesToFile($first, $record);
        }

        if ($handler instanceof GroupHandler) {
            $children = $this->readProperty($handler, 'handlers', []);

            if (!is_array($children)) {
                return false;
            }

            foreach ($children as $child) {
                if (
                    $child instanceof HandlerInterface
                    && $child->isHandling($record)
                    && $this->handlerWritesToFile($child, $record)
                ) {
                    return true;
                }
            }

            return false;
        }

        if ($handler instanceof FingersCrossedHandler) {
            $buffering = (bool) $this->readProperty($handler, 'buffering', false);

            if ($buffering) {
                $passthruLevel = $this->readProperty($handler, 'passthruLevel');
                $passesThru = $passthruLevel !== null
                    && method_exists($passthruLevel, 'includes')
                    && $passthruLevel->includes($record->level);

                if (!$passesThru) {
                    $stopBuffering = (bool) $this->readProperty($handler, 'stopBuffering', true);

                    if ($stopBuffering) {
                        return false;
                    }

                    $strategy = $this->readProperty($handler, 'activationStrategy');

                    if (
                        !is_object($strategy)
                        || !method_exists($strategy, 'isHandlerActivated')
                        || !$strategy->isHandlerActivated($record)
                    ) {
                        return false;
                    }
                }
            }

            $inner = $this->readProperty($handler, 'handler');

            return $inner instanceof HandlerInterface
                && $inner->isHandling($record)
                && $this->handlerWritesToFile($inner, $record);
        }

        if (
            $handler instanceof FilterHandler
            || $handler instanceof BufferHandler
            || $handler instanceof HandlerWrapper
        ) {
            $inner = $this->readProperty($handler, 'handler');

            return $inner instanceof HandlerInterface
                && $inner->isHandling($record)
                && $this->handlerWritesToFile($inner, $record);
        }

        return false;
    }

    private function streamHandlerWritesToFile(StreamHandler $handler): bool
    {
        $url = $handler->getUrl();

        if (is_string($url) && $url !== '') {
            return !$this->isNullTarget($url);
        }

        $stream = $handler->getStream();

        if (is_resource($stream)) {
            $meta = stream_get_meta_data($stream);
            $uri = (string) ($meta['uri'] ?? '');

            return ($meta['wrapper_type'] ?? '') === 'plainfile' && !$this->isNullTarget($uri);
        }

        return false;
    }

    private function isNullTarget(string $path): bool
    {
        $normalized = strtolower(str_replace('\\', '/', $path));

        if (str_starts_with($normalized, 'php://') || $normalized === '/dev/null' || $normalized === '//./nul') {
            return true;
        }

        if (PHP_OS_FAMILY === 'Windows') {
            return basename($normalized) === 'nul';
        }

        return $normalized === 'nul';
    }

    private function handlerStopsBubbling(HandlerInterface $handler): bool
    {
        if ($handler instanceof NullHandler) {
            return true;
        }

        if ($handler instanceof NoopHandler) {
            return false;
        }

        if ($handler instanceof AbstractHandler) {
            return !$handler->getBubble();
        }

        if ($handler instanceof HandlerWrapper) {
            $inner = $this->readProperty($handler, 'handler');

            return $inner instanceof HandlerInterface && $this->handlerStopsBubbling($inner);
        }

        if (
            $handler instanceof GroupHandler
            || $handler instanceof FingersCrossedHandler
            || $handler instanceof FilterHandler
        ) {
            return !(bool) $this->readProperty($handler, 'bubble', true);
        }

        return false;
    }

    private function readProperty(object $object, string $property, mixed $default = null): mixed
    {
        $reflection = new ReflectionObject($object);

        while ($reflection !== false) {
            if ($reflection->hasProperty($property)) {
                $prop = $reflection->getProperty($property);

                if (PHP_VERSION_ID < 80100) {
                    $prop->setAccessible(true);
                }

                return $prop->getValue($object);
            }

            $reflection = $reflection->getParentClass();
        }

        return $default;
    }

    private function resolveLocation(MessageLogged $event): string
    {
        if (isset($event->context['exception']) && $event->context['exception'] instanceof Throwable) {
            $e = $event->context['exception'];

            return $e->getFile() . ' on line : ' . $e->getLine();
        }

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        $vendorPath = DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR;

        foreach ($trace as $index => $frame) {
            $file = $frame['file'] ?? '';

            if ($file === '' || str_contains($file, $vendorPath)) {
                continue;
            }

            $caller = $trace[$index + 1] ?? [];
            $class = $caller['class'] ?? '';
            $function = $caller['function'] ?? '';

            if ($class !== '' || $function !== '') {
                return trim("{$class} {$function}") . ' on line : ' . ($frame['line'] ?? 0);
            }

            return $file . ' on line : ' . ($frame['line'] ?? 0);
        }

        return 'unknown';
    }
}