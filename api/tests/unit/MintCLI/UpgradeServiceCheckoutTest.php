<?php

namespace MintHCM\Tests\Unit\MintCLI;

require_once __DIR__ . '/../../../../legacy/MintCLI/vendor/autoload.php';

use MintHCM\MintCLI\Services\UpgradeService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Output\BufferedOutput;

final class UpgradeServiceCheckoutTest extends TestCase
{
    private const COMPILED = 'legacy/include/javascript/alerts.js';
    private const SOURCE = 'legacy/jssource/src_files/include/javascript/alerts.js';
    private const WITHOUT_SOURCE = 'legacy/include/javascript/custom.js';

    private string $previousDir;
    private string $workDir;

    protected function setUp(): void
    {
        $this->previousDir = getcwd();
        $this->workDir = sys_get_temp_dir() . '/upgrade-checkout-' . uniqid();
        mkdir($this->workDir . '/legacy/include/javascript', 0777, true);
        mkdir($this->workDir . '/legacy/jssource/src_files/include/javascript', 0777, true);
        chdir($this->workDir);

        $this->git('init -q');
        $this->commitVersion('v1');
    }

    protected function tearDown(): void
    {
        chdir($this->previousDir);
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->workDir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($files as $file) {
            @chmod($file->getPathname(), 0777);
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->workDir);
    }

    public function testRebuiltCompiledJsDoesNotBlockCheckout(): void
    {
        $this->commitVersion('v2');
        $this->git('checkout -q v1');
        file_put_contents(self::COMPILED, 'rebuilt');

        $this->assertTrue($this->createService()->gitCheckout('v2'));
        $this->assertSame('compiled v2', file_get_contents(self::COMPILED));
    }

    public function testRebuiltCompiledJsRemovedFromTargetTagDoesNotBlockCheckout(): void
    {
        $this->git('rm -q ' . self::COMPILED);
        $this->git('commit -q -m v2');
        $this->git('tag v2');
        $this->git('checkout -q v1');
        file_put_contents(self::COMPILED, 'rebuilt');

        $this->assertTrue($this->createService()->gitCheckout('v2'));
        $this->assertFileDoesNotExist(self::COMPILED);
    }

    public function testLocalChangeInJsWithoutSourceIsKeptAndBlocksCheckout(): void
    {
        $this->commitVersion('v2');
        $this->git('checkout -q v1');
        file_put_contents(self::WITHOUT_SOURCE, 'admin change');

        $this->assertFalse($this->createService()->gitCheckout('v2'));
        $this->assertSame('admin change', file_get_contents(self::WITHOUT_SOURCE));
    }

    private function createService(): UpgradeService
    {
        return new UpgradeService(new BufferedOutput());
    }

    private function commitVersion(string $version): void
    {
        file_put_contents(self::SOURCE, "source {$version}");
        file_put_contents(self::COMPILED, "compiled {$version}");
        file_put_contents(self::WITHOUT_SOURCE, "plain {$version}");
        $this->git('add legacy');
        $this->git("commit -q -m {$version}");
        $this->git("tag {$version}");
    }

    private function git(string $command): void
    {
        exec("git -c user.name=test -c user.email=test@example.com -c core.autocrlf=false {$command} 2>&1", $output, $code);
        $this->assertSame(0, $code, implode("\n", $output));
    }
}
