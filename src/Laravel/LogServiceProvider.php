<?php

declare(strict_types=1);

namespace Deniscosmin21\LogServicePhp\Laravel;

use Deniscosmin21\LogServicePhp\Facades\LogData;
use Deniscosmin21\LogServicePhp\Services\FileService;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\ServiceProvider;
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
                LogData::details($type, $event->message)
                    ->location($this->resolveLocation($event));
            } catch (Throwable $exception) {
                // Ignore any exceptions thrown while logging to avoid infinite loops
            } finally {
                $this->isHandling = false;
            }
        });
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