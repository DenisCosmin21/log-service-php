<?php

namespace Deniscosmin21\LogServicePhp\Services;

class FileService
{
    private static array $env = [];

    public function findFile(string $fileName): ?string
    {
        $filePath = dirname(__DIR__, 5) . DIRECTORY_SEPARATOR . $fileName;

        if (!file_exists($filePath)) {
            return null;
        }

        return realpath($filePath) ?: $filePath;
    }

    public function readEnvFile(?string $filePath): array
    {
        $env = [];
        if ($filePath === null || !file_exists($filePath)) {
            return $env;
        }

        $lines = file($filePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return $env;
        }

        foreach ($lines as $line) {
            $trimmedLine = trim($line);
            if ($trimmedLine === '' || str_starts_with($trimmedLine, '#') || !str_contains($line, '=')) {
                continue;
            }

            [$name, $value] = explode('=', $line, 2);
            $name = trim($name);
            if ($name === '') {
                continue;
            }

            $value = trim($value);
            $len = strlen($value);
            $isQuoted = $len >= 2 && (
                ($value[0] === '"' && $value[$len - 1] === '"') ||
                ($value[0] === "'" && $value[$len - 1] === "'")
            );

            if ($isQuoted) {
                $value = substr($value, 1, -1);
            } elseif (($commentPos = strpos($value, '#')) !== false) {
                $value = trim(substr($value, 0, $commentPos));
            }

            $env[$name] = $value;
        }

        return $env;
    }

    public function getLogFile(string $type) : string
    {
        $mainPath = dirname(__DIR__, 5);

        $fileName = self::getEnv('LOG_' . strtoupper($type) . '_PATH');

        if($fileName == '')
            $fileName = "log_records/all.log";

        if(!is_dir($mainPath . DIRECTORY_SEPARATOR . 'log_records'))
            mkdir($mainPath . DIRECTORY_SEPARATOR . 'log_records', 0755, true);

        return $mainPath . DIRECTORY_SEPARATOR . $fileName;
    }

    public static function getEnv(string $key): string
    {
        if (isset(self::$env[$key])) {
            return (string) self::$env[$key];
        }

        if (isset($_ENV[$key])) {
            return (string) $_ENV[$key];
        }

        if (isset($_SERVER[$key])) {
            return (string) $_SERVER[$key];
        }

        $value = getenv($key);

        return $value !== false ? $value : '';
    }

    public static function setEnv(array $env): void
    {
        self::$env = $env;
    }
}