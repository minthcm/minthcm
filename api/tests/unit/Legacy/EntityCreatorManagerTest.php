<?php

namespace MintHCM\Tests\Unit\Legacy;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Regression for #191877: with $sugar_config['stack_trace_errors'] enabled the error handler
 * printed PHP warnings as HTML, Smarty fetch() captured them and they ended up in the
 * generated Doctrine entities.
 */
final class EntityCreatorManagerTest extends TestCase
{
    private const LEGACY_DIR = __DIR__ . '/../../../../legacy';

    private string $workDir;
    private string $previousDir;

    protected function setUp(): void
    {
        $this->previousDir = getcwd();
        $this->workDir = sys_get_temp_dir() . '/entity_creator_test_' . bin2hex(random_bytes(6));
        // EntityCreator writes entities to '../api/app/Entities/' relative to the legacy dir (cwd)
        mkdir($this->workDir . '/legacy', 0755, true);
    }

    protected function tearDown(): void
    {
        chdir($this->previousDir);
        $this->removeDir($this->workDir);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testWarningRaisedWhileRenderingEntityIsLoggedAndNotWrittenToEntity(): void
    {
        $this->loadEntityCreator();
        $logger = $this->installLogger();

        // Simulates StackTraceErrorHandler: prints every PHP error to the output
        set_error_handler(static function (int $errno, string $errstr): bool {
            echo '<b>[Warning]</b> ' . $errstr . ' display_stack_trace';
            return true;
        });

        global $beanList, $dictionary;
        $beanList = [];
        $dictionary = [
            'PhpUnitProbe' => [
                // Rendered by Smarty inside fetch() - raises a warning while the output is buffered
                'table' => new WarningOnRenderValue('phpunit_probe'),
                'doctrineEntity' => [],
                'fields' => [
                    'id' => ['name' => 'id', 'type' => 'id'],
                    'name' => ['name' => 'name', 'type' => 'varchar', 'len' => 255],
                ],
                'relationships' => [],
            ],
        ];

        chdir($this->workDir . '/legacy');
        ob_start();
        \EntityCreatorManager::createEntities();
        $output = ob_get_clean();

        $entity = file_get_contents($this->workDir . '/api/app/Entities/PhpUnitProbe.php');
        restore_error_handler();

        self::assertSame('', $output);
        self::assertStringContainsString('@ORM\Table(name="phpunit_probe")', $entity);
        self::assertStringNotContainsString('display_stack_trace', $entity);
        self::assertStringNotContainsString('<b>', $entity);
        self::assertContains(
            'EntityCreator: ' . WarningOnRenderValue::WARNING,
            array_map(static fn (string $msg): string => strstr($msg, ' in ', true), $logger->warnings)
        );
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testPreviousErrorHandlerIsRestoredAfterCreatingEntities(): void
    {
        $this->loadEntityCreator();
        $this->installLogger();

        $handler = static fn (): bool => true;
        set_error_handler($handler);

        global $beanList, $dictionary;
        $beanList = [];
        $dictionary = [];

        \EntityCreatorManager::createEntities();

        $active = set_error_handler(static fn (): bool => true);
        restore_error_handler();
        restore_error_handler();

        self::assertSame($handler, $active);
    }

    private function loadEntityCreator(): void
    {
        if (!defined('sugarEntry')) {
            define('sugarEntry', true);
        }
        // Without a '_cstm' table no custom entity is generated
        if (!class_exists('DBManagerFactory', false)) {
            eval('class DBManagerFactory { public static function getInstance() { return new class { public function getTablesArray(): array { return []; } }; } }');
        }
        chdir(self::LEGACY_DIR);
        require_once 'include/EntityCreator/EntityCreatorManager.php';
    }

    private function installLogger(): object
    {
        $logger = new class {
            public array $warnings = [];

            public function warn(string $message): void
            {
                $this->warnings[] = $message;
            }

            public function __call(string $name, array $arguments): void
            {
            }
        };
        $GLOBALS['log'] = $logger;

        return $logger;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($items as $item) {
            $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}

final class WarningOnRenderValue
{
    public const WARNING = 'phpunit probe warning';

    public function __construct(private string $value)
    {
    }

    public function __toString(): string
    {
        trigger_error(self::WARNING, E_USER_WARNING);
        return $this->value;
    }
}
