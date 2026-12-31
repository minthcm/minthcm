<?php

namespace MintHCM\Tests\Unit\MintLogic;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * MintLogic rules run in the API, whose working directory is api/. The legacy \BeanFactory
 * includes module files by paths relative to legacy/, so there getBean() silently returns false
 * and a validator reading the related record always sees an empty one (#200812).
 *
 * Rules must load records with MintHCM\Data\BeanFactory, which runs the legacy code inside legacy/.
 */
final class LegacyBeanAccessTest extends TestCase
{
    private const API_BEAN_FACTORY = 'MintHCM\Data\BeanFactory';

    private const RULE_DIRECTORIES = [
        __DIR__ . '/../../../lib/MintLogic',
        __DIR__ . '/../../../custom/lib/MintLogic',
    ];

    public static function ruleFiles(): array
    {
        $files = [];
        foreach (self::RULE_DIRECTORIES as $directory) {
            if (!is_dir($directory)) {
                continue;
            }
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));
            foreach ($iterator as $file) {
                if ('php' === $file->getExtension()) {
                    $path = realpath($file->getPathname());
                    $files[$path] = [$path];
                }
            }
        }
        ksort($files);
        return $files;
    }

    #[DataProvider('ruleFiles')]
    public function testRuleDoesNotUseLegacyBeanFactory(string $file): void
    {
        $this->assertSame([], $this->findLegacyBeanFactoryCalls(file_get_contents($file)), "{$file}: use " . self::API_BEAN_FACTORY);
    }

    public function testDetectsLegacyBeanFactoryInRuleWithoutImport(): void
    {
        $code = "<?php\nreturn [fn(\$bean) => BeanFactory::getBean('Workplaces', \$bean->workplace_id)];";

        $this->assertSame([2], $this->findLegacyBeanFactoryCalls($code));
    }

    public function testDetectsFullyQualifiedLegacyBeanFactory(): void
    {
        $code = "<?php\nuse MintHCM\\Data\\BeanFactory;\n\$a = \\BeanFactory::getBean('Rooms', '1');";

        $this->assertSame([3], $this->findLegacyBeanFactoryCalls($code));
    }

    public function testAcceptsApiBeanFactory(): void
    {
        $imported = "<?php\nuse MintHCM\\Data\\BeanFactory;\n\$a = BeanFactory::getBean('Rooms', '1');";
        $qualified = "<?php\n\$a = MintHCM\\Data\\BeanFactory::getBean('Rooms', '1');";

        $this->assertSame([], $this->findLegacyBeanFactoryCalls($imported));
        $this->assertSame([], $this->findLegacyBeanFactoryCalls($qualified));
    }

    /**
     * @return int[] lines of BeanFactory:: calls that resolve to the legacy global class
     */
    private function findLegacyBeanFactoryCalls(string $code): array
    {
        $tokens = $this->codeTokens($code);
        $imports_api_factory = $this->importsApiBeanFactory($tokens);
        $lines = [];
        foreach ($tokens as $index => $token) {
            if (!isset($tokens[$index + 1]) || T_DOUBLE_COLON !== $tokens[$index + 1]->id) {
                continue;
            }
            $is_legacy = match ($token->id) {
                T_NAME_FULLY_QUALIFIED => '\BeanFactory' === $token->text,
                T_STRING => 'BeanFactory' === $token->text && !$imports_api_factory,
                default => false,
            };
            if ($is_legacy) {
                $lines[] = $token->line;
            }
        }
        return $lines;
    }

    /**
     * @param \PhpToken[] $tokens
     */
    private function importsApiBeanFactory(array $tokens): bool
    {
        foreach ($tokens as $index => $token) {
            if (T_USE === $token->id && in_array($tokens[$index + 1]->text ?? '', [self::API_BEAN_FACTORY, '\\' . self::API_BEAN_FACTORY], true)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @return \PhpToken[] tokens without whitespace and comments, reindexed
     */
    private function codeTokens(string $code): array
    {
        return array_values(array_filter(\PhpToken::tokenize($code), static fn(\PhpToken $token): bool => !$token->isIgnorable()));
    }
}
