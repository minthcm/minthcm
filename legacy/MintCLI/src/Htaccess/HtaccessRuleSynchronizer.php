<?php

namespace MintHCM\MintCLI\Htaccess;

/**
 * Pure string logic of the additive .htaccess synchronization: finds required rules missing from an
 * existing file and appends them, never touching or removing existing lines. No file I/O.
 */
class HtaccessRuleSynchronizer
{
    /**
     * A rule is present when the file contains an identical line (ignoring surrounding whitespace).
     *
     * @param string[] $rules
     * @return string[]
     */
    public function missingRules(string $content, array $rules): array
    {
        $lines = array_map('trim', preg_split('/\R/', $content));
        return array_values(array_filter($rules, fn(string $rule) => !in_array(trim($rule), $lines, true)));
    }

    /**
     * @param string[] $missing
     */
    public function appendRules(string $content, array $missing): string
    {
        if (empty($missing)) {
            return $content;
        }
        $separator = ($content === '' || str_ends_with($content, "\n")) ? '' : "\n";
        return $content . $separator . "\n" . HtaccessSecurityRules::BLOCK_COMMENT . "\n" . implode("\n", $missing) . "\n";
    }

    public function detectBasePath(string $content): ?string
    {
        if (!preg_match('/^\s*RewriteBase\s+(\S+)/mi', $content, $matches)) {
            return null;
        }
        return $matches[1];
    }
}
