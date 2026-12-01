<?php

use MintHCM\MintCLI\Services\DatabaseService;

#[\AllowDynamicProperties]
class InstallService
{
    const STATUSFILE = __DIR__ . '/assets/status.json';
    const LAST_INSTALL_STEP = 24;

    public function clearStatusJson()
    {
        $statusFile = __DIR__ . '/assets/status.json';
        if (file_exists($statusFile)) {
            $file = fopen($statusFile, 'w');
            fclose($file);
        }
    }

    /**
     * Adds another step to the status.json file in the format:
     * $step_number (int): $message (string) 
     */
    public function setMintInstallStatus(int $step, string $message): void
    {
        $statusFile = self::STATUSFILE;
        $statusData = [];

        if (file_exists($statusFile)) {
            $existingData = json_decode(file_get_contents($statusFile), true);
            if (is_array($existingData)) {
                $statusData = $existingData;
            }
        }

        $statusData[$step] = $message;
        $encodedStatusData = json_encode($statusData, JSON_PRETTY_PRINT);
        file_put_contents($statusFile, $encodedStatusData);
    }

    public function setMintInstallError(string $message): void
    {
        $statusFile = self::STATUSFILE;
        $statusData = [];

        if (file_exists($statusFile)) {
            $existingData = json_decode(file_get_contents($statusFile), true);
            if (is_array($existingData)) {
                $statusData = $existingData;
            }
        }

        $statusData['error'] = $message;
        file_put_contents($statusFile, json_encode($statusData, JSON_PRETTY_PRINT));
    }

    public function readMintInstallStatus(string $statusFile = self::STATUSFILE): array
    {
        if (file_exists($statusFile)) {
            $existingData = json_decode(file_get_contents($statusFile), true);
            if (is_array($existingData)) {
                $error = $existingData['error'] ?? null;
                $numericKeys = array_filter(array_keys($existingData), 'is_numeric');
                if (!empty($numericKeys)) {
                    $latestStepKey = max($numericKeys);
                    $latestStepValue = $existingData[$latestStepKey];
                    return ["step" => $latestStepKey, "message" => $latestStepValue, "error" => $error];
                }
                if ($error) {
                    return ["step" => null, "message" => '', "error" => $error];
                }
            }
        }
        return ["step" => null, "message" => '', "error" => null];
    }
}
