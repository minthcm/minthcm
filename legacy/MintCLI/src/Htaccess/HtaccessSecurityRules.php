<?php

namespace MintHCM\MintCLI\Htaccess;

/**
 * Single source of truth for the security rules required in the root .htaccess.
 *
 * Rules are mod_alias RedirectMatch directives (not mod_rewrite) because mod_alias configuration is
 * merged into subdirectories, while subdirectories with their own RewriteEngine (legacy/, mcp/)
 * ignore the parent's RewriteRule set. RedirectMatch matches the full URL path, so directory rules are
 * anchored with the instance base path; "/+" also matches repeated slashes, which older Apache versions
 * (or MergeSlashes Off) do not collapse ("/++" before a lookahead, so it cannot backtrack into it).
 */
class HtaccessSecurityRules
{
    const BLOCK_COMMENT = '# MintHCM security rules: deny everything that is not meant to be public';

    const BLOCKED_ROOT_DIRECTORIES = ['docker', 'tests', 'scripts', 'upgrade', 'install', 'kanban', 'releaseNotes'];

    const BLOCKED_FILE_NAMES = [
        'composer\.(json|lock)',
        'package(-lock)?\.json',
        'installed\.json',
        'upgrade\.state\.json',
        'phpunit\.xml',
        'phpstan(-baseline)?\.neon',
        'tsconfig\.json',
        'sonar-project\.properties',
        'skills-lock\.json',
    ];

    const BLOCKED_EXTENSIONS = ['env', 'log', 'lock', 'sql', 'sh', 'bak', 'swp', 'un~', 'neon', 'ini'];

    /**
     * @param string $base_path instance base path, e.g. "/" or "/minthcm"
     * @return string[]
     */
    public function getRootRules(string $base_path): array
    {
        $root = $this->getAnchoredRootPattern($base_path);
        return array_merge($this->getBasePathIndependentRules(), [
            'RedirectMatch 404 ' . $root . '(' . implode('|', self::BLOCKED_ROOT_DIRECTORIES) . ')(/|$)',
            'RedirectMatch 404 ' . $root . 'MintCLI$',
            'RedirectMatch 404 ' . $root . 'vue/++(?!dist(/|$))',
            'RedirectMatch 404 ' . $root . 'mcp/+((vendor|Auth|Capabilities|Server)(/|$)|apps/++(?!dist(/|$)))',
            'RedirectMatch 404 ' . $root . 'legacy/+(vendor/+composer|upload|custom/+blowfish|cache/+diagnostic)(/|$)',
            'Options -Indexes',
        ]);
    }

    /**
     * "^/+" followed by every base path segment and "/+", e.g. "/minthcm" -> "^/+minthcm/+".
     */
    private function getAnchoredRootPattern(string $base_path): string
    {
        $pattern = '^/+';
        foreach (array_filter(explode('/', $base_path), fn(string $segment) => $segment !== '') as $segment) {
            $pattern .= preg_quote($segment) . '/+';
        }
        return $pattern;
    }

    /**
     * Rules that do not depend on the base path — usable before installation, when it is not known yet.
     *
     * @return string[]
     */
    public function getBasePathIndependentRules(): array
    {
        return [
            'RedirectMatch 404 /\.(?!well-known(/|$))',
            'RedirectMatch 404 (?i)/(' . implode('|', self::BLOCKED_FILE_NAMES) . ')$',
            'RedirectMatch 404 (?i)\.(' . implode('|', self::BLOCKED_EXTENSIONS) . ')$',
            // Separate line (not in BLOCKED_EXTENSIONS) so instances already synced get it added as a single rule.
            // Supersedes the template's <FilesMatch "\.md"> block, which the additive sync cannot add.
            'RedirectMatch 404 (?i)\.md$',
        ];
    }

    /**
     * Pre-installation counterpart of the base-path anchored directory rules: relative RewriteRule lines
     * for the bootstrap .htaccess. "install" is left out — the installer must stay reachable.
     *
     * @return string[]
     */
    public function getPreInstallRewriteRules(): array
    {
        $directories = array_diff(self::BLOCKED_ROOT_DIRECTORIES, ['install']);
        return [
            'RewriteRule ^(' . implode('|', $directories) . ')(/|$) - [R=404,L]',
            'RewriteRule ^MintCLI$ - [R=404,L]',
            'RewriteRule ^vue/(?!dist(/|$)) - [R=404,L]',
        ];
    }

    public function renderRootRules(string $base_path): string
    {
        return self::BLOCK_COMMENT . "\n" . implode("\n", $this->getRootRules($base_path));
    }
}
