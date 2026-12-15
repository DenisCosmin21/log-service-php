<?php

namespace Deniscosmin21\LogServicePhp\Repositories;

use Deniscosmin21\LogServicePhp\Services\FileService;

class RequestRepository
{
    private const DEFAULT_API_URL = 'https://logs.mezoni.ro/api/logs';

    private $curl;

    public function __construct()
    {
        $url = trim(FileService::getEnv('LOG_API_URL'));
        if ($url === '') {
            $url = self::DEFAULT_API_URL;
        }

        $this->curl = curl_init($url);
        curl_setopt_array($this->curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);
    }

    public function sendLogs(array $logs, string $key, string $password) : array
    {
        curl_setopt($this->curl, CURLOPT_USERPWD, "$key:$password");
        curl_setopt($this->curl, CURLOPT_POSTFIELDS, json_encode($logs));

        $response = curl_exec($this->curl);

        return [
            'code' => curl_getinfo($this->curl, CURLINFO_HTTP_CODE),
            'response' => $response !== false ? json_decode($response, true) : null,
            'error' => curl_error($this->curl),
        ];
    }

    public function saveFailedLog(string $message, string $error, string $location)
    {
        $payload = $message . '[Server error response] : ' . $error . PHP_EOL;
        file_put_contents($location, $payload, FILE_APPEND | LOCK_EX);
    }
}