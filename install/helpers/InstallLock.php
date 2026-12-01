<?php

require_once __DIR__ . '/../InstallService.php';

/**
 * Decides whether the web installer is locked. An installed instance (legacy/config.php exists) is locked
 * unless $sugar_config['installer_locked'] is explicitly false; a missing flag locks (fail-closed).
 * A recent running installation stays unlocked, because config.php with installer_locked is written in the
 * middle of the backend installation while the UI still polls the status endpoint. After a recent failed
 * installation only the status endpoint stays readable, so the UI can show the error instead of "completed".
 */
#[\AllowDynamicProperties]
class InstallLock
{
    const IN_PROGRESS_MAX_IDLE_SECONDS = 3600;

    private $service;
    private $configFile;
    private $configOverrideFile;
    private $statusFile;

    public function __construct(
        ?InstallService $service = null,
        string $configFile = __DIR__ . '/../../legacy/config.php',
        string $configOverrideFile = __DIR__ . '/../../legacy/config_override.php',
        string $statusFile = InstallService::STATUSFILE
    ) {
        $this->service = $service ?? new InstallService();
        $this->configFile = $configFile;
        $this->configOverrideFile = $configOverrideFile;
        $this->statusFile = $statusFile;
    }

    public function isLocked(bool $isStatusRequest = false): bool
    {
        if (!file_exists($this->configFile)) {
            return false;
        }
        $status = $this->readRecentUnfinishedStatus();
        if ($status !== null) {
            return !empty($status['error']) && !$isStatusRequest;
        }
        return $this->readInstallerLockedFlag() !== false;
    }

    /**
     * Unfinished = the status file reports a step before the last one (installation running, or failed with
     * an error). The idle limit keeps a status file left behind by a crashed or abandoned installation from
     * unlocking the installer forever. Returns null when there is no recent unfinished installation.
     */
    private function readRecentUnfinishedStatus(): ?array
    {
        $status = $this->service->readMintInstallStatus($this->statusFile);
        if (empty($status['step']) || $status['step'] >= InstallService::LAST_INSTALL_STEP) {
            return null;
        }
        if (time() - filemtime($this->statusFile) > self::IN_PROGRESS_MAX_IDLE_SECONDS) {
            return null;
        }
        return $status;
    }

    private function readInstallerLockedFlag()
    {
        $sugar_config = [];
        foreach ([$this->configFile, $this->configOverrideFile] as $file) {
            if (file_exists($file)) {
                $sugar_config = $this->includeConfigFile($file, $sugar_config);
            }
        }
        return $sugar_config['installer_locked'] ?? null;
    }

    /**
     * Includes a legacy config file in an isolated scope; the file reads and modifies $sugar_config.
     */
    private function includeConfigFile(string $file, array $sugar_config): array
    {
        include $file;
        return $sugar_config;
    }
}
