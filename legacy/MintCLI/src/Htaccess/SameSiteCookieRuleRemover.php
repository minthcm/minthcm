<?php

namespace MintHCM\MintCLI\Htaccess;

/**
 * Pure string logic that removes the cookie rule written by the installers since #110405:
 *
 *     # MINTHCM #110405 START
 *     Header always edit Set-Cookie ^(.*)$ $1;HttpOnly;Secure;SameSite=None;
 *     # MINTHCM #110405 END
 *
 * The rule appends a second `SameSite` attribute to every Set-Cookie header and browsers use the last
 * one, so it overrides the PHP session cookie settings (`session_cookie_samesite`, default Lax).
 *
 * Only the exact lines of that block are removed (compared after trim), every other directive is left
 * untouched and line endings are preserved. The installers used to glue the END marker to the next
 * rule ("# MINTHCM #110405 ENDRedirectMatch 403 .*\.log$"), which turned that rule into a comment;
 * the remainder after the marker is kept as a separate line, so the rule works again.
 * No file I/O.
 */
class SameSiteCookieRuleRemover
{
    const MARKER_START = '# MINTHCM #110405 START';
    const MARKER_END   = '# MINTHCM #110405 END';
    const RULE         = 'Header always edit Set-Cookie ^(.*)$ $1;HttpOnly;Secure;SameSite=None;';

    public function removeRule(string $content): string
    {
        $lines  = preg_split('/(?<=\n)/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $result = '';

        foreach ($lines as $line) {
            $trimmed = trim($line);

            if ($trimmed === self::MARKER_START || $trimmed === self::RULE || $trimmed === self::MARKER_END) {
                continue;
            }

            if (str_starts_with(ltrim($line), self::MARKER_END)) {
                $result .= $this->keepRemainderAfterEndMarker($line);
                continue;
            }

            $result .= $line;
        }

        return $result;
    }

    /**
     * True when the file still has any Header directive that forces SameSite=None on cookies —
     * the exact installer block is removed by removeRule(), a hand-edited variant is not.
     */
    public function hasForcedSameSiteNone(string $content): bool
    {
        return preg_match('/^[ \t]*Header\b[^\r\n]*\bSet-Cookie\b[^\r\n]*SameSite=None/mi', $content) === 1;
    }

    private function keepRemainderAfterEndMarker(string $line): string
    {
        $remainder = substr(ltrim($line), strlen(self::MARKER_END));

        return trim($remainder) === '' ? '' : $remainder;
    }
}
