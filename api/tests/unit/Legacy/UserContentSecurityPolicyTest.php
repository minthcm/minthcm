<?php

namespace MintHCM\Tests\Unit\Legacy;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Smarty;
use SmartyException;
use Sugar_Smarty;
use UserContentSecurityPolicy;

// shared with the legacy layer, which the API test bootstrap does not autoload
require_once __DIR__ . '/../../../../legacy/vendor/smarty/smarty/libs/Smarty.class.php';
require_once __DIR__ . '/../../../../legacy/include/Smarty/UserContentSecurityPolicy.php';
require_once __DIR__ . '/fixtures/sugar-smarty-stubs.php';
require_once __DIR__ . '/../../../../legacy/include/Sugar_Smarty.php';

/**
 * GHSA-4w5v-954v-vpmq: user-edited template content (Advanced PDF Templates) must not be able to
 * execute PHP through Smarty.
 */
final class UserContentSecurityPolicyTest extends TestCase
{
    private string $compileDir;

    protected function setUp(): void
    {
        $this->compileDir = sys_get_temp_dir() . '/mint_smarty_sandbox_' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->compileDir, 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->compileDir . '*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->compileDir);
    }

    private function smarty(bool $sandboxed = true): Smarty
    {
        $smarty = new Smarty();
        $smarty->setCompileDir($this->compileDir);
        $smarty->auto_literal = false;
        $smarty->muteUndefinedOrNullWarnings();
        $smarty->registerPlugin(Smarty::PLUGIN_MODIFIER, 'strtoupper', 'strtoupper');
        $smarty->assign('name', 'Anna');
        $smarty->assign('items', ['a', 'b']);
        if ($sandboxed) {
            UserContentSecurityPolicy::apply($smarty);
        }
        return $smarty;
    }

    private function render(Smarty $smarty, string $template): string
    {
        return $smarty->fetch('string:' . $template);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenTemplates(): array
    {
        return [
            'php function call' => ["{system('echo pwned')}"],
            'php function as modifier' => ["{'echo pwned'|system}"],
            'php function in if' => ["{if system('echo pwned')}x{/if}"],
            'include file' => ["{include file='/etc/passwd'}"],
            'fetch file' => ["{fetch file='/etc/passwd'}"],
            'eval plugin' => ["{eval var='{1+1}'}"],
            'math plugin' => ["{math equation='1+1'}"],
            'superglobal' => ['{$smarty.server.PATH}'],
            'constant' => ['{$smarty.const.PHP_VERSION}'],
            'static class' => ['{Smarty::SMARTY_VERSION}'],
            'template object' => ['{$smarty.template_object->smarty}'],
        ];
    }

    #[DataProvider('forbiddenTemplates')]
    public function testForbiddenConstructsAreRejected(string $template): void
    {
        $this->expectException(SmartyException::class);

        $this->render($this->smarty(), $template);
    }

    public function testForbiddenConstructsDoNotLeakOutput(): void
    {
        ob_start();
        try {
            $this->render($this->smarty(), "<p>{system('echo pwned')}</p>");
            self::fail('The template should have been rejected');
        } catch (SmartyException $e) {
            // expected
        } finally {
            $output = ob_get_clean();
        }

        self::assertStringNotContainsString('pwned', (string) $output);
    }

    public function testVariablesAndModifiersWork(): void
    {
        $smarty = $this->smarty();

        self::assertSame('Anna', $this->render($smarty, '{$name}'));
        self::assertSame('ANNA', $this->render($smarty, '{$name|strtoupper}'));
        self::assertSame('Anna&amp;', $this->render($smarty, '{$name}&amp;'));
        self::assertSame('2', $this->render($smarty, '{$items|count}'));
        self::assertSame('2', $this->render($smarty, '{count($items)}'));
    }

    public function testControlStructuresWork(): void
    {
        $smarty = $this->smarty();

        self::assertSame('Y', $this->render($smarty, "{if \$name == 'Anna'}Y{else}N{/if}"));
        self::assertSame('Z', $this->render($smarty, "{if \$name == 'x'}Y{elseif \$name == 'Anna'}Z{else}N{/if}"));
        self::assertSame('a,b,', $this->render($smarty, '{foreach $items as $i}{$i},{/foreach}'));
        self::assertSame('E', $this->render($smarty, '{foreach $none as $i}{$i}{foreachelse}E{/foreach}'));
        self::assertSame('ab', $this->render($smarty, '{section name=s loop=$items}{$items[s]}{/section}'));
        self::assertSame('Anna', $this->render($smarty, '{assign var=copy value=$name}{$copy}'));
        self::assertSame('set', $this->render($smarty, '{if isset($name)}set{/if}'));
        self::assertSame('{}', $this->render($smarty, '{ldelim}{rdelim}'));
    }

    public function testSecondOrderInjectionThroughRecordValueIsRejected(): void
    {
        // a record field value that reaches a second render pass (e.g. inside a <repeat> block)
        $smarty = $this->smarty();
        $smarty->assign('name', "{system('echo pwned')}");
        $firstPass = $this->render($smarty, '{$name}');

        $this->expectException(SmartyException::class);
        $this->render($this->smarty(), $firstPass);
    }

    public function testPreviouslyCompiledUnsandboxedTemplateDoesNotBypassPolicy(): void
    {
        $template = "{strtoupper('pwned')}";

        // compiled and cached in the same compile dir without the sandbox (as before the fix)
        self::assertSame('PWNED', $this->render($this->smarty(false), $template));
        self::assertNotEmpty(glob($this->compileDir . '*'), 'the unsandboxed template should have been compiled');

        $this->expectException(SmartyException::class);
        $this->render($this->smarty(), $template);
    }

    public function testOnlyPlainValuesAreAssignable(): void
    {
        self::assertTrue(UserContentSecurityPolicy::isAssignableValue(null));
        self::assertTrue(UserContentSecurityPolicy::isAssignableValue('text'));
        self::assertTrue(UserContentSecurityPolicy::isAssignableValue(12));
        self::assertTrue(UserContentSecurityPolicy::isAssignableValue(false));
        self::assertFalse(UserContentSecurityPolicy::isAssignableValue(new \stdClass()));
        self::assertTrue(UserContentSecurityPolicy::isAssignableValue(['a', 1, null]));
        self::assertFalse(UserContentSecurityPolicy::isAssignableValue(['a', new \stdClass()]));
    }

    public function testInfoLeakingSmartyVariablesAndModifiersAreRejected(): void
    {
        foreach (['{$smarty.version}', '{$smarty.template}', '{$smarty.current_dir}', '{$name|debug_print_var}'] as $template) {
            try {
                $this->render($this->smarty(), $template);
                self::fail("Template should have been rejected: $template");
            } catch (SmartyException $e) {
                self::assertNotEmpty($e->getMessage());
            }
        }
    }

    public function testSugarSmartySandboxDoesNotExposeApplicationConfig(): void
    {
        $GLOBALS['sugar_config'] = ['dbconfig' => ['db_password' => 'SECRET_DB_PW'], 'unique_key' => 'UK123'];
        $GLOBALS['app_strings'] = ['LBL' => 'x'];
        $GLOBALS['app_list_strings'] = ['l' => ['a']];
        $GLOBALS['mod_strings'] = ['M' => 'y'];

        // legacy code requires its files relative to the legacy root
        $includePath = get_include_path();
        set_include_path(__DIR__ . '/../../../../legacy' . PATH_SEPARATOR . $includePath);

        try {
            $smarty = new Sugar_Smarty();
            $smarty->setCompileDir($this->compileDir);
            $smarty->setTemplateDir('.');

            // a trusted template still gets the application variables ...
            self::assertSame('SECRET_DB_PW', $smarty->fetch('string:{$APP_CONFIG.dbconfig.db_password}'));

            // ... a sandboxed one only gets what is assigned to it
            $sandboxed = new Sugar_Smarty();
            $sandboxed->setCompileDir($this->compileDir);
            $sandboxed->assign('APP_CONFIG', ['leak' => 'earlier assignment']);
            $sandboxed->assign('name', 'Anna');
            $sandboxed->enableUserContentSandbox();

            foreach (['APP_CONFIG.dbconfig.db_password', 'APP_CONFIG.unique_key', 'APP.LBL', 'MOD.M', 'APP_LIST_STRINGS.l.0'] as $path) {
                self::assertSame('', $sandboxed->fetch('string:{$' . $path . '}'), $path);
            }
            self::assertSame('Anna', $sandboxed->fetch('string:{$name}'));
        } finally {
            set_include_path($includePath);
            unset($GLOBALS['sugar_config'], $GLOBALS['app_strings'], $GLOBALS['app_list_strings'], $GLOBALS['mod_strings']);
        }
    }

    public function testApplyUsesIsolatedCompileId(): void
    {
        $smarty = $this->smarty();

        self::assertSame(UserContentSecurityPolicy::COMPILE_ID, $smarty->compile_id);
        self::assertInstanceOf(UserContentSecurityPolicy::class, $smarty->security_policy);
    }
}
