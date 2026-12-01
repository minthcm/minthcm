<?php
/**
 * Post-upgrade script: add the missing security rules (deny .git, dotfiles, development directories,
 * manifests, logs, ...) to the instance root .htaccess.
 *
 * From 4.3.7 on the `upgrade` command runs this sync as its own step on every upgrade. The command that
 * performs the upgrade to 4.3.7 is still the previous version's one (4.3.5 or 4.3.6, loaded before the checkout), so this script
 * runs the new `htaccess:sync` command in a separate process, i.e. with the code that was just checked out.
 *
 * Idempotent: only missing rules are appended, existing lines are never changed.
 * WARN-only for a missing root .htaccess / RewriteBase; fails only when the file cannot be written.
 */

use Symfony\Component\Console\Output\OutputInterface;

return function (OutputInterface $output): bool
{
    // upgrade/4.3.7/post_upgrade/ -> project root is three levels up.
    $root_dir = realpath(__DIR__ . '/../../..');
    $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($root_dir . '/MintCLI') . ' htaccess:sync --no-interaction 2>&1';

    $previous_dir = getcwd();
    chdir($root_dir);
    exec($command, $lines, $exit_code);
    chdir($previous_dir);

    foreach ($lines as $line) {
        $output->writeln('  ' . $line);
    }

    if ($exit_code !== 0) {
        $output->writeln('  <error>htaccess:sync failed (exit code ' . $exit_code . '). Run "php MintCLI htaccess:sync" manually.</error>');
        return false;
    }
    return true;
};
