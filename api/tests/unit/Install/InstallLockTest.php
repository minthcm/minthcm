<?php

namespace MintHCM\Tests\Unit\Install;

require_once __DIR__ . '/../../../../install/helpers/InstallLock.php';

use InstallLock;
use InstallService;
use PHPUnit\Framework\TestCase;

final class InstallLockTest extends TestCase
{
    private string $workDir;

    protected function setUp(): void
    {
        $this->workDir = sys_get_temp_dir() . '/install-lock-' . uniqid();
        mkdir($this->workDir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->workDir . '/*') ?: []);
        @rmdir($this->workDir);
    }

    public function testUnlockedWithoutConfig(): void
    {
        $this->assertFalse($this->lock()->isLocked());
    }

    public function testLockedWhenConfigSetsInstallerLocked(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        $this->assertTrue($this->lock()->isLocked());
    }

    public function testLockedWhenFlagIsMissing(): void
    {
        $this->writeConfig(['site_url' => 'http://localhost']);
        $this->assertTrue($this->lock()->isLocked());
    }

    public function testUnlockedOnlyByExplicitFalse(): void
    {
        $this->writeConfig(['installer_locked' => false]);
        $this->assertFalse($this->lock()->isLocked());
    }

    public function testConfigOverrideWins(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        file_put_contents($this->workDir . '/config_override.php', "<?php\n\$sugar_config['installer_locked'] = false;\n");
        $this->assertFalse($this->lock()->isLocked());
    }

    public function testUnlockedWhileInstallationIsInProgress(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        $this->writeStatus([1 => 'Setting up Doctrine...', 5 => 'Setting up basic configuration...']);
        $this->assertFalse($this->lock()->isLocked());
    }

    public function testLockedAfterLastInstallStep(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        $this->writeStatus([InstallService::LAST_INSTALL_STEP => 'Setting up htacess...']);
        $this->assertTrue($this->lock()->isLocked());
    }

    public function testOnlyStatusIsReadableRightAfterFailedInstallation(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        $this->writeStatus([5 => 'Setting up basic configuration...', 'error' => 'Backend installation failed']);
        $this->assertFalse($this->lock()->isLocked(true));
        $this->assertTrue($this->lock()->isLocked());
    }

    public function testLockedWhenFailedInstallationIsStale(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        $this->writeStatus([5 => 'Setting up basic configuration...', 'error' => 'Backend installation failed']);
        touch($this->statusFile(), time() - InstallLock::IN_PROGRESS_MAX_IDLE_SECONDS - 60);
        clearstatcache();
        $this->assertTrue($this->lock()->isLocked());
    }

    public function testLockedWhenUnfinishedStatusIsStale(): void
    {
        $this->writeConfig(['installer_locked' => true]);
        $this->writeStatus([5 => 'Setting up basic configuration...']);
        touch($this->statusFile(), time() - InstallLock::IN_PROGRESS_MAX_IDLE_SECONDS - 60);
        clearstatcache();
        $this->assertTrue($this->lock()->isLocked(true));
    }

    private function lock(): InstallLock
    {
        return new InstallLock(
            new InstallService(),
            $this->workDir . '/config.php',
            $this->workDir . '/config_override.php',
            $this->statusFile()
        );
    }

    private function statusFile(): string
    {
        return $this->workDir . '/status.json';
    }

    private function writeConfig(array $config): void
    {
        file_put_contents($this->workDir . '/config.php', "<?php\n\$sugar_config = " . var_export($config, true) . ";\n");
    }

    private function writeStatus(array $status): void
    {
        file_put_contents($this->statusFile(), json_encode($status));
    }
}
