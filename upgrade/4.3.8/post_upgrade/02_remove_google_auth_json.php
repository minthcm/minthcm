<?php
/**
 * Post-upgrade script: Remove the google_auth_json setting (#188326).
 *
 * 4.3.8 drops Google Calendar sync, so the Google API credentials kept in
 * $sugar_config['google_auth_json'] are no longer used. The key may live in
 * legacy/config.php (default config, '' value) and in legacy/config_override.php
 * (saved by the removed Google Calendar settings page).
 *
 * Only the single google_auth_json entry is removed - the rest of each file is
 * left byte-for-byte untouched (no re-export of the whole config array).
 *
 * WARN-only: if the key is present in an unexpected form it prints manual steps
 * and returns true. Idempotent: skips files without the key.
 */

use Symfony\Component\Console\Output\OutputInterface;

return function (OutputInterface $output): bool
{
    // upgrade/4.3.8/post_upgrade/ -> project root is three levels up.
    $legacy_dir = __DIR__ . '/../../../legacy';

    $files = [
        // 'google_auth_json' => '...',  (inside $sugar_config = array(...))
        $legacy_dir . '/config.php' => "/^[ \t]*'google_auth_json'[ \t]*=>[ \t]*(?:'[^'\\\\]*'|true|false|null|\d+)[ \t]*,[ \t]*\R/mi",
        // $sugar_config['google_auth_json'] = ...;
        $legacy_dir . '/config_override.php' => "/^[ \t]*\\\$sugar_config\['google_auth_json'\][ \t]*=[ \t]*[^;\r\n]*;[ \t]*\R/m",
    ];

    foreach ($files as $file => $pattern) {
        $name = 'legacy/' . basename($file);

        if (!file_exists($file)) {
            $output->writeln("  <comment>{$name} not found. Skipping.</comment>");
            continue;
        }

        $content = file_get_contents($file);
        if (strpos($content, 'google_auth_json') === false) {
            $output->writeln("  <info>{$name} has no google_auth_json entry. Skipping.</info>");
            continue;
        }

        $updated = preg_replace($pattern, '', $content, -1, $count);
        if ($updated === null || $count === 0 || strpos($updated, 'google_auth_json') !== false) {
            $output->writeln("  <comment>WARNING: Could not remove google_auth_json from {$name} automatically.</comment>");
            $output->writeln("  <comment>Remove the google_auth_json entry manually - it is no longer used.</comment>");
            continue;
        }

        // Keep the .php extension: the file holds credentials and must never be served as plain text.
        $backup = substr($file, 0, -strlen('.php')) . '.bak.4.3.8.php';
        if (!file_exists($backup) && !@copy($file, $backup)) {
            $output->writeln("  <error>Could not back up {$name} to " . basename($backup) . ". Aborting.</error>");
            return false;
        }

        if (file_put_contents($file, $updated, LOCK_EX) === false) {
            $output->writeln("  <error>Failed to write {$name}.</error>");
            return false;
        }

        $output->writeln("  <info>Removed google_auth_json from {$name} (backup: " . basename($backup) . ").</info>");
    }

    return true;
};
