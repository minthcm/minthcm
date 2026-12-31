<?php

namespace MintHCM\Tests\Unit\PDFGenerator;

use ArrayObject;
use PDFTemplateRenderer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Smarty;
use SmartyCompilerException;
use Smarty_Internal_TemplateCompilerBase;

require_once dirname(__DIR__, 4) . '/legacy/vendor/smarty/smarty/libs/Smarty.class.php';
require_once dirname(__DIR__, 4) . '/legacy/modules/PDFGenerator/lib/PDFTemplateRenderer.php';

/**
 * Runs in separate processes: the Sugar Smarty plugins (legacy/include/Smarty/plugins) declare the same
 * functions as the stock ones, which other suites load into the shared PHPUnit process.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PDFTemplateRendererTest extends TestCase
{
    private string $temp_dir;

    protected function setUp(): void
    {
        $this->temp_dir = sys_get_temp_dir() . '/mint_pdf_sandbox_' . uniqid();
        mkdir($this->temp_dir . '/templates_c', 0777, true);
        mkdir($this->temp_dir . '/templates', 0777, true);
        file_put_contents($this->temp_dir . '/templates/secret.tpl', 'SECRET');
        Smarty_Internal_TemplateCompilerBase::$_tag_objects = [];
    }

    protected function tearDown(): void
    {
        Smarty_Internal_TemplateCompilerBase::$_tag_objects = [];
        $this->removeDirectory($this->temp_dir);
    }

    #[DataProvider('phpFunctionCallProvider')]
    public function testPhpFunctionCallIsRejectedAndNotExecuted(string $template): void
    {
        $marker = $this->temp_dir . '/pwned';

        try {
            $this->render(sprintf($template, $marker));
            self::fail('Template with a PHP function call was rendered');
        } catch (SmartyCompilerException $e) {
            self::assertStringContainsString('not allowed by security setting', $e->getMessage());
        }
        self::assertFileDoesNotExist($marker);
    }

    public static function phpFunctionCallProvider(): array
    {
        return [
            'system' => ["{system('touch %s')}"],
            'shell_exec' => ["{shell_exec('touch %s')}"],
            'in expression' => ["{if shell_exec('touch %s')}x{/if}"],
        ];
    }

    #[DataProvider('forbiddenTagProvider')]
    public function testForbiddenTagIsRejected(string $template): void
    {
        $this->expectException(SmartyCompilerException::class);
        $this->expectExceptionMessage('not allowed by security setting');

        $this->render($template);
    }

    public static function forbiddenTagProvider(): array
    {
        return [
            'sugar_include' => ["{sugar_include type='php' file='upload/1'}"],
            'sugar_run_helper' => ["{sugar_run_helper include='upload/1' func='x'}"],
            'include' => ["{include file='config.php'}"],
            'eval' => ["{eval var='{system(\"id\")}'}"],
            'fetch' => ["{fetch file='/etc/passwd'}"],
            'math' => ["{math equation='1+1'}"],
            'config_load' => ["{config_load file='x.conf'}"],
            'function' => ["{function name=f}x{/function}"],
        ];
    }

    #[DataProvider('forbiddenExpressionProvider')]
    public function testForbiddenExpressionIsRejected(string $template): void
    {
        $this->expectException(SmartyCompilerException::class);

        $this->render($template);
    }

    public static function forbiddenExpressionProvider(): array
    {
        return [
            'static class method' => ['{Smarty_Internal_TemplateCompilerBase::getTagCompiler()}'],
            'static class constant' => ['{Smarty::SMARTY_VERSION}'],
            'template object' => ['{$smarty.template_object->smarty->security_policy}'],
            'constant' => ['{$smarty.const.PHP_VERSION}'],
            'bare constant' => ['{PHP_VERSION}'],
            'superglobal' => ['{$smarty.server.PATH}'],
            'environment' => ['{$smarty.env.PATH}'],
            'modifier outside allowlist' => ["{\$name|regex_replace:'/j/':'x'}"],
            'php function as modifier' => ['{$name|md5}'],
        ];
    }

    public function testRegisteredModifierOutsideAllowlistIsRejected(): void
    {
        $smarty = $this->createSmarty();
        $smarty->registerPlugin(Smarty::PLUGIN_MODIFIER, 'preg_match', 'preg_match');
        $smarty->registerPlugin(Smarty::PLUGIN_MODIFIER, 'strval', 'strval');

        self::assertSame('joe', (new PDFTemplateRenderer())->render($smarty, '{$name|strval}', ['name' => 'joe']));

        $this->expectException(SmartyCompilerException::class);
        (new PDFTemplateRenderer())->render($this->withModifier('preg_match'), "{\$name|preg_match:'/j/'}", ['name' => 'joe']);
    }

    public function testRegisteredFunctionPluginIsRejected(): void
    {
        $smarty = $this->createSmarty();
        $smarty->registerPlugin(Smarty::PLUGIN_FUNCTION, 'leak', fn() => 'LEAK');

        $this->expectException(SmartyCompilerException::class);
        (new PDFTemplateRenderer())->render($smarty, '{leak}', []);
    }

    public function testObjectVariablesAreNotExposed(): void
    {
        $object = new ArrayObject(['secret' => 'SECRET']);

        $result = $this->render('[{$obj}][{$list.0}]', ['obj' => $object, 'list' => [$object]]);

        self::assertSame('[][]', $result);
    }

    public function testOnlyGivenVariablesAreVisible(): void
    {
        // Mirrors Sugar_Smarty, whose fetch() assigns APP_CONFIG ($sugar_config with the db password).
        $smarty = new class extends Smarty {
            public function fetch($template = null, $cache_id = null, $compile_id = null, $parent = null)
            {
                $this->assign('APP_CONFIG', ['db_password' => 'SECRET']);
                return parent::fetch($template, $cache_id, $compile_id, $parent);
            }
        };
        $this->configureSmarty($smarty);
        $smarty->assign('earlier', 'SECRET');

        $result = (new PDFTemplateRenderer())->render(
            $smarty,
            '[{$APP_CONFIG.db_password}][{$earlier}][{$name}]',
            ['name' => 'joe']
        );

        self::assertSame('[][][joe]', $result);
    }

    public function testAllowedSubsetIsRendered(): void
    {
        $template = '{$name}|{$name|upper}|'
            . '{if $n > 1}many{elseif $n == 1}one{else}none{/if}|'
            . '{foreach $items as $item}{$item},{foreachelse}empty{/foreach}|'
            . '{foreach $none as $item}{$item}{foreachelse}empty{/foreach}|'
            . "{\$date|string_format:'[%s]'}|{\$missing|default:'-'}|"
            . "{\$name|escape:'html'}|{\$name|truncate:2:''}|{\$amount|number_format:2}|"
            . "{\$date|date_format:'%Y/%m/%d'}";

        $result = $this->render($template, [
            'name' => 'joe<b>',
            'n' => 1,
            'items' => ['a', 'b'],
            'none' => [],
            'date' => '2024-03-15',
            'missing' => '',
            'amount' => 1234.5,
        ]);

        self::assertSame('joe<b>|JOE<B>|one|a,b,|empty|[2024-03-15]|-|joe&lt;b&gt;|jo|1,234.50|2024/03/15', $result);
    }

    public function testDateFormatPluginLoadsWithoutSmartyInScope(): void
    {
        // A compiled template loaded from cache requires the plugin in a scope without $smarty.
        (static function (): void {
            require_once dirname(__DIR__, 4) . '/legacy/include/Smarty/plugins/modifier.date_format.php';
        })();

        self::assertSame('2024/03/15', @\smarty_modifier_date_format('2024-03-15', '%Y/%m/%d'));
    }

    public function testTagCompilerCachedOutsideSandboxDoesNotBypassPolicy(): void
    {
        $unsandboxed = $this->createSmarty();
        self::assertSame('SECRET', $unsandboxed->fetch("string:{include file='secret.tpl'}"));

        $this->expectException(SmartyCompilerException::class);
        $this->render("{include file='secret.tpl' x=1}");
    }

    public function testTagRejectedInSandboxStillCompilesOutsideIt(): void
    {
        try {
            $this->render("{include file='secret.tpl'}{if 1}x{/if}");
            self::fail('Sandbox accepted {include}');
        } catch (SmartyCompilerException $e) {
        }

        $unsandboxed = $this->createSmarty();
        self::assertSame('SECRETy', $unsandboxed->fetch("string:{include file='secret.tpl' y=1}{if 1}y{/if}"));
    }

    public function testTemplateCompiledWithoutPolicyIsNotReused(): void
    {
        $template = '{$smarty.const.PHP_INT_SIZE}';
        $unsandboxed = $this->createSmarty();
        self::assertSame((string) PHP_INT_SIZE, $unsandboxed->fetch('string:' . $template));

        $this->expectException(SmartyCompilerException::class);
        $this->render($template);
    }

    private function render(string $template, array $variables = ['name' => 'joe']): string
    {
        return (new PDFTemplateRenderer())->render($this->createSmarty(), $template, $variables);
    }

    private function createSmarty(): Smarty
    {
        return $this->configureSmarty(new Smarty());
    }

    private function configureSmarty(Smarty $smarty): Smarty
    {
        $smarty->setCompileDir($this->temp_dir . '/templates_c');
        $smarty->setTemplateDir($this->temp_dir . '/templates');
        $smarty->setCacheDir($this->temp_dir . '/cache');
        // Sugar plugins (sugar_include, sugar_run_helper...) next to the stock ones, as in Sugar_Smarty.
        $smarty->setPluginsDir([dirname(__DIR__, 4) . '/legacy/include/Smarty/plugins', SMARTY_PLUGINS_DIR]);
        $smarty->muteUndefinedOrNullWarnings();
        return $smarty;
    }

    private function withModifier(string $name): Smarty
    {
        $smarty = $this->createSmarty();
        $smarty->registerPlugin(Smarty::PLUGIN_MODIFIER, $name, $name);
        return $smarty;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ('.' === $entry || '..' === $entry) {
                continue;
            }
            $path = $dir . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($dir);
    }
}
