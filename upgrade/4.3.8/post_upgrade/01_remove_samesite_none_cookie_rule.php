<?php
/**
 * Post-upgrade script: remove the "Header always edit Set-Cookie … SameSite=None" rule (#110405)
 * from legacy/.htaccess and from the root .htaccess.
 *
 * Installers up to 4.3.7 wrote the rule. It appends a second SameSite attribute to every
 * Set-Cookie header and browsers use the last one, so it overrides the SameSite value that PHP sets
 * for the session cookie (session_cookie_samesite, default Lax) and re-enables cross-site cookies.
 * Installers from 4.3.8 no longer write it.
 *
 * Removes only the exact block written by the installers (see SameSiteCookieRuleRemover); every other
 * directive stays. Where the END marker was glued to the next rule (the .log block turned into a
 * comment), the rule is restored as a separate line.
 *
 * Instances that need cross-site cookies (SAML IdP posting back to the ACS URL, MintHCM embedded in
 * an iframe on another domain) set $sugar_config['session_cookie_samesite'] = 'None' in
 * config_override.php (requires HTTPS).
 *
 * Idempotent: skips files without the rule. WARN-only: a rule edited by hand is reported with manual
 * steps, not removed; the script returns false only when a backup or a write fails.
 */

use MintHCM\MintCLI\Htaccess\SameSiteCookieRuleRemover;
use Symfony\Component\Console\Output\OutputInterface;

return function (OutputInterface $output): bool
{
    // upgrade/4.3.8/post_upgrade/ -> project root is three levels up.
    $root = __DIR__ . '/../../..';

    if (!class_exists(SameSiteCookieRuleRemover::class)) {
        $output->writeln('  <comment>WARNING: SameSiteCookieRuleRemover not found. Remove the "Header always edit Set-Cookie ... SameSite=None" rule from legacy/.htaccess and .htaccess manually.</comment>');
        return true;
    }

    $remover = new SameSiteCookieRuleRemover();
    $files   = [
        'legacy/.htaccess' => $root . '/legacy/.htaccess',
        '.htaccess'        => $root . '/.htaccess',
    ];

    foreach ($files as $label => $path) {
        if (!is_file($path)) {
            $output->writeln("  <comment>No {$label} found. Skipping.</comment>");
            continue;
        }

        $current = file_get_contents($path);
        if ($current === false) {
            $output->writeln("  <error>Could not read {$label}.</error>");
            return false;
        }

        $updated = $remover->removeRule($current);

        if ($updated !== $current) {
            $backup = $path . '.bak.4.3.8';
            if (!file_exists($backup) && !@copy($path, $backup)) {
                $output->writeln('  <error>Could not back up ' . $label . ' to ' . basename($backup) . '. Aborting update.</error>');
                return false;
            }
            $output->writeln('  Backed up ' . $label . ' to: ' . basename($backup));

            if (file_put_contents($path, $updated) === false) {
                $output->writeln("  <error>Failed to write updated {$label}.</error>");
                return false;
            }
            $output->writeln("  <info>SameSite=None cookie rule removed from {$label}.</info>");
        } else {
            $output->writeln("  <info>{$label} has no installer SameSite=None cookie rule. Skipping.</info>");
        }

        if ($remover->hasForcedSameSiteNone($updated)) {
            $output->writeln("  <comment>WARNING: {$label} still forces SameSite=None on cookies (rule edited manually). Remove that Header directive by hand; set session_cookie_samesite in config_override.php if cross-site cookies are required.</comment>");
        }
    }

    return true;
};
