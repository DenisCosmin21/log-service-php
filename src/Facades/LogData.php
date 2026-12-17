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
            self::$logger[$key][$hash] = self::mergeDuplicateLog(self::$logger[$key][$hash], $log);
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

    private static function mergeDuplicateLog(array $existing, array $incoming): array
    {
        $existingPriority = self::notificationPriority($existing['send_notification'] ?? 'false');
        $incomingPriority = self::notificationPriority($incoming['send_notification'] ?? 'false');

        if ($incomingPriority > $existingPriority) {
            $existing['send_notification'] = $incoming['send_notification'];
        }

        $existingEmails = self::parseEmailList((string) ($existing['email_list'] ?? ''));
        $incomingEmails = self::parseEmailList((string) ($incoming['email_list'] ?? ''));
        if ($incomingEmails !== []) {
            $existing['email_list'] = implode(',', array_values(array_unique(array_merge($existingEmails, $incomingEmails))));
        }

        $incomingPhone = trim((string) ($incoming['phone_number'] ?? ''));
        if ($incomingPhone !== '' && trim((string) ($existing['phone_number'] ?? '')) === '') {
            $existing['phone_number'] = $incomingPhone;
        }

        return $existing;
    }

    private static function notificationPriority(mixed $value): int
    {
        if ($value === false || $value === null) {
            return 0;
        }

        $normalized = strtolower(trim((string) $value));

        return match ($normalized) {
            '', '0', 'false' => 0,
            'email_and_sms' => 2,
            default => 1,
        };
    }

    /**
     * @return string[]
     */
    private static function parseEmailList(string $emailList): array
    {
        if (trim($emailList) === '') {
            return [];
        }

        return array_values(array_filter(
            array_map('trim', explode(',', $emailList)),
            static fn (string $email): bool => $email !== ''
        ));
    }
}

