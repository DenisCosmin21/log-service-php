<?php

declare(strict_types=1);

namespace Deniscosmin21\LogServicePhp;

use Deniscosmin21\LogServicePhp\Facades\LogData as LogDataFacade;
use Deniscosmin21\LogServicePhp\Services\FileService;

class LogData
{
    private string $source = '';
    private string $type = '';
    private string $details = '';
    private string $send_notification = 'false';
    private string $email_list = '';
    private string $location = '';
    private string $phone_number = '';
    private array $credentials = [];

    public function __construct()
    {
        $this->source = FileService::getEnv('SOURCE');

        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 4);
        if (isset($trace[2])) {
            $caller = $trace[2];
            $class = $caller['class'] ?? '';
            $function = $caller['function'] ?? '';
            $line = $trace[1]['line'] ?? 0;

            $this->location = $class . ' ' . $function . ' on line : ' . $line;
        } elseif (isset($trace[1]) || isset($trace[0])) {
            $caller = $trace[1] ?? $trace[0];
            $file = $caller['file'] ?? '';
            $line = $caller['line'] ?? 0;

            $this->location = $file . ' on line : ' . $line;
        }
    }

    public function info(string $details = ''): self
    {
        return $this->details('info', $details);
    }

    public function error(string $details = ''): self
    {
        return $this->details('error', $details);
    }

    public function warning(string $details = ''): self
    {
        return $this->details('warning', $details);
    }

    public function success(string $details = ''): self
    {
        return $this->details('success', $details);
    }

    public function credentials(string|array $key, ?string $value = null): self
    {
        $this->credentials = is_array($key)
            ? $key
            : ['key' => $key, 'value' => $value];

        return $this;
    }

    public function source(string $source): self
    {
        $this->source = $source;
        return $this;
    }

    public function details(string $type = 'info', string $details = ''): self
    {
        $this->type = $type;
        $this->details = $details;
        return $this;
    }

    public function email(string|array $email_list): self
    {
        $this->send_notification = 'email';
        $this->email_list = is_string($email_list) ? $email_list : implode(',', $email_list);

        return $this;
    }

    public function location(string $location): self
    {
        $this->location = $location;
        return $this;
    }

    public function sms(string $phone_number): self
    {
        $this->send_notification = 'email_and_sms';
        $this->phone_number = $phone_number;

        return $this;
    }

    public function toArray(): array
    {
        return [
            'source' => $this->source,
            'type' => $this->type,
            'details' => $this->details,
            'send_notification' => $this->send_notification,
            'email_list' => $this->email_list,
            'location' => $this->location,
            'phone_number' => $this->phone_number,
            'credentials' => $this->credentials,
        ];
    }

    public function __destruct()
    {
        if (isset($this->credentials['key']) && isset($this->credentials['value'])) {
            LogDataFacade::saveLog($this->toArray(), (string) $this->credentials['key']);
        } else {
            LogDataFacade::saveLog($this->toArray());
        }
    }
}

