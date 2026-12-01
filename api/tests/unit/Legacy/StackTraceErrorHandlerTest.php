<?php

namespace MintHCM\Tests\Unit\Legacy;

use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

/**
 * Regression for #191877: with $sugar_config['stack_trace_errors'] enabled the error handler
 * also reported errors the code deliberately silenced (@ operator, error_reporting(0)),
 * so they ended up as HTML in legacy responses.
 */
final class StackTraceErrorHandlerTest extends TestCase
{
    private const LEGACY_DIR = __DIR__ . '/../../../../legacy';
    private const MISSING_FILE = '/nonexistent-stack-trace-handler-test';

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testErrorSilencedWithAtOperatorIsNotReported(): void
    {
        $this->loadUtils();
        $logger = $this->installLogger();
        set_error_handler('StackTraceErrorHandler', E_ALL);

        ob_start();
        $result = @file_get_contents(self::MISSING_FILE);
        $output = ob_get_clean();
        $lastError = error_get_last();
        restore_error_handler();

        self::assertFalse($result);
        self::assertSame('', $output);
        self::assertSame([], $logger->messages);
        // The standard PHP handling still runs, so the code can read the silenced error
        self::assertStringContainsString(self::MISSING_FILE, $lastError['message'] ?? '');
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testErrorSilencedWithErrorReportingZeroIsNotReported(): void
    {
        $this->loadUtils();
        $logger = $this->installLogger();
        set_error_handler('StackTraceLogOnlyErrorHandler', E_ALL);

        $previousLevel = error_reporting(0);
        file_get_contents(self::MISSING_FILE);
        error_reporting($previousLevel);
        restore_error_handler();

        self::assertSame([], $logger->messages);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testNotSilencedErrorIsLoggedWithoutOutput(): void
    {
        $this->loadUtils();
        $logger = $this->installLogger();
        set_error_handler('StackTraceLogOnlyErrorHandler', E_ALL);

        ob_start();
        trigger_error('phpunit warning', E_USER_WARNING);
        $output = ob_get_clean();
        restore_error_handler();

        self::assertSame('', $output);
        self::assertCount(1, $logger->messages);
        self::assertStringContainsString('phpunit warning', $logger->messages[0]);
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function testErrorLevelExcludedOnlyByConfigurationIsStillReported(): void
    {
        $this->loadUtils();

        error_reporting(E_ALL & ~E_DEPRECATED);

        self::assertFalse(\isErrorSilenced(E_DEPRECATED));
        self::assertFalse(\isErrorSilenced(E_WARNING));
    }

    private function loadUtils(): void
    {
        if (!defined('sugarEntry')) {
            define('sugarEntry', true);
        }
        chdir(self::LEGACY_DIR);
        require_once 'include/utils.php';
        // Loaded by the legacy composer autoloader, which the API tests do not register
        require_once 'include/ErrorMessageException.php';
        require_once 'include/ErrorMessage.php';
    }

    private function installLogger(): object
    {
        if (!class_exists('LoggerManager', false)) {
            eval('class LoggerManager { public static $logger; public static function getLogger() { return self::$logger; } }');
        }
        $logger = new class {
            public array $messages = [];

            public function __call(string $name, array $arguments): void
            {
                $this->messages[] = (string)($arguments[0] ?? '');
            }
        };
        \LoggerManager::$logger = $logger;

        return $logger;
    }
}
