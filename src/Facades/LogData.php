<?php

namespace Deniscosmin21\LogServicePhp\Facades;

use Deniscosmin21\LogServicePhp\LogData as Logger;
use Deniscosmin21\LogServicePhp\Repositories\RequestRepository;
use Deniscosmin21\LogServicePhp\Services\FileService;
use Deniscosmin21\LogServicePhp\Services\RequestService;

class LogData
{
    private const BATCH_SIZE = 20;

    private static array $logger = [];

    public static function __callStatic($name, $arguments)
    {
        $log = new Logger();
        return $log->$name(...$arguments);
    }

    public static function toArray() : array
    {
        if (count(self::$logger) > 0) {
            return self::$logger;
        }
        return [];
    }

    public static function saveLog(array $log, string $key = 'main')
    {
        $hash = self::generateLogHash($log);

        if (isset(self::$logger[$key][$hash])) {
            return;
        }

        self::$logger[$key][$hash] = $log;

        if (count(self::$logger[$key]) >= self::BATCH_SIZE) {
            self::flush();
        }
    }

    public static function flush(): void
    {
        if (empty(self::$logger)) {
            return;
        }

        $logs = array_map('array_values', self::$logger);
        self::$logger = [];

        $requestService = new RequestService(new RequestRepository(), new FileService());
        $requestService->sendLogs($logs);
    }

    private static function generateLogHash(array $log): string
    {
        $type = (string) ($log['type'] ?? '');
        $location = self::stripLineNumber((string) ($log['location'] ?? ''));
        $message = (string) ($log['details'] ?? '');

        return hash('sha256', $type . '||' . $location . '|' . $message);
    }

    private static function stripLineNumber(string $location): string
    {
        $withoutLine = preg_replace('/\s*on line\s*:\s*\d+\s*$/i', '', $location);

        return trim($withoutLine ?? $location);
    }
}

