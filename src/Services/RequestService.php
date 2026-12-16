<?php

namespace Deniscosmin21\LogServicePhp\Services;

use Deniscosmin21\LogServicePhp\Repositories\RequestRepository;

class RequestService
{
    private RequestRepository $repository;
    private FileService $fileService;

    /**
     * @param RequestRepository $repository
     */
    public function __construct(RequestRepository $repository, FileService $fileService)
    {
        $this->repository = $repository;
        $this->fileService = $fileService;
    }

    public function sendLogs(array $logsCategories)
    {
        if(count($logsCategories) == 0)
            return;

        foreach($logsCategories as $key => $logs) {
            if(count($logs) == 0)
                continue;

            $logs = array_values($logs);

            if ($key == 'main') {
                $apiKey = FileService::getEnv('API_KEY');
                $apiPassword = FileService::getEnv('API_PASSWORD');
            } else {
                $firstLog = reset($logs);
                $apiKey = (string) $key;
                $apiPassword = $firstLog['credentials']['value'] ?? '';
            }

            foreach ($logs as &$log) {
                if (is_array($log)) {
                    unset($log['credentials']);
                }
            }
            unset($log);

            $resp = $this->repository->sendLogs($logs, $apiKey, $apiPassword);

            if ($resp['code'] < 200 || $resp['code'] >= 300 || $resp['error'] != '' || isset($resp['response']['errors'])) {
                $errors = [];

                if ($resp['error'] != '') {
                    $errors = $this->buildServerErrorResponse($resp['error'], count($logs));
                } elseif (isset($resp['response']['errors'])) {
                    $errors = $resp['response']['errors'];
                } elseif (isset($resp['response']['message'])) {
                    $errors = $this->buildServerErrorResponse($resp['response']['message'], count($logs));
                } else {
                    $errors = $this->buildServerErrorResponse('HTTP ' . $resp['code'], count($logs));
                }

                $this->saveFailedLogs($logs, $errors);
            }
        }
    }

    private function saveFailedLogs(array $logs, array $errors)
    {
        foreach ($errors as $idLog => $error) {
            $errorMessage = is_array($error)
                ? implode('; ', array_map(static fn ($item) => is_scalar($item) ? (string) $item : (string) json_encode($item), $error))
                : (string) $error;

            if (!isset($logs[$idLog])) {
                $message = '[ERROR log, in date : ' . date('Y-m-d h:i:sa') . '] : Key : ' . $idLog . ' ';
                $this->repository->saveFailedLog($message, $errorMessage, $this->fileService->getLogFile('error'));
                continue;
            }

            $message = $this->createLogMessage($logs[$idLog]);
            $this->repository->saveFailedLog($message, $errorMessage, $this->fileService->getLogFile($logs[$idLog]['type'] ?? 'error'));
        }
    }

    private function createLogMessage($log) : string
    {
        $date = date('Y-m-d');
        $time = date('h:i:sa');

        $type = $log['type'] ?? '';
        $details = $log['details'] ?? '';
        $location = $log['location'] ?? '';

        $message = '[' . strtoupper($type) . ' log, in date : ' . $date . ' ' . $time . ']';
        $message = $message . ' : Detalii : ' . $details . ' Locatie : ' . $location;

        return $message;
    }

    private function buildServerErrorResponse(string $error, int $count) : array
    {
        $errors = [];

        for($i = 0; $i < $count; $i++) {
            $errors[$i] = $error;
        }

        return $errors;
    }
}