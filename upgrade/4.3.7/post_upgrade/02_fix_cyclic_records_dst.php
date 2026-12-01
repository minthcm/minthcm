<?php
/**
 * Post-upgrade script: fix cyclic Meetings/Calls/WorkSchedules shifted by a DST change.
 *
 * Up to 4.3.5 the Vue recurrence (repeat_type in lower case: daily, every_weekday,
 * weekly, every_two_weeks, monthly, yearly, custom) calculated occurrences in UTC
 * and gave every occurrence the parent's UTC time. Occurrences on the other side of
 * a DST change are therefore 1h off in the user's local time. Since 4.3.7 the
 * occurrences are calculated in the user's time zone (CyclicDatesCalculator).
 *
 * For each such series the script moves every untouched occurrence to the parent's
 * local time. An occurrence counts as untouched when its UTC time equals the
 * parent's UTC time (an occurrence edited by hand keeps its own time). The local
 * date of the occurrence is the parent's local date shifted by the same number of
 * days as in UTC, so occurrences near midnight stay on the intended day. The
 * occurrence keeps its own duration.
 *
 * Legacy series (repeat_type Daily, Weekly, ... - capitalised) are calculated in
 * local time and are not touched: repeat_type is compared with BINARY, because the
 * column collation is case-insensitive.
 *
 * Time zone of a series, in order: the 'timezone' preference of the assigned user,
 * of the creator, then $sugar_config['timezone'] / ['default_timezone'], then UTC.
 * The assigned user's current preference is not necessarily the zone the series was
 * created in.
 *
 * Not fixed: every_weekday / custom (days of week) series starting near local
 * midnight may have occurrences on the wrong weekday (weekdays were resolved on the
 * UTC date). They are listed as warnings for a manual check.
 *
 * Only MintHCM data is changed. The list of fixed series is printed so occurrences
 * synchronised with external calendars (Teams, Outlook, Google) can be resynced.
 *
 * The dates are changed with direct SQL, so ElasticSearch is reindexed afterwards
 * (only when something was fixed). A failed reindex does not abort the upgrade.
 *
 * Idempotent: a fixed occurrence no longer has the parent's UTC time, so a second
 * run finds nothing to fix.
 */

use Symfony\Component\Console\Output\OutputInterface;

return function (OutputInterface $output): bool
{
    // upgrade/4.3.7/post_upgrade/ -> project root is three levels up.
    $legacy_dir = __DIR__ . '/../../../legacy';
    $config_files = [$legacy_dir . '/config.php', $legacy_dir . '/config_override.php'];

    $mint_cli = __DIR__ . '/../../../MintCLI';
    $tables = ['meetings', 'calls', 'workschedules'];
    $repeat_types = ['daily', 'every_weekday', 'weekly', 'every_two_weeks', 'monthly', 'yearly', 'custom'];
    $day_of_week_types = ['every_weekday', 'custom'];
    $db_format = 'Y-m-d H:i:s';
    $time_format = 'H:i:s';
    $utc = new DateTimeZone('UTC');

    if (!file_exists($config_files[0])) {
        $output->writeln('  <comment>legacy/config.php not found. Skipping (a fresh install has no data to fix).</comment>');
        return true;
    }

    $read_config = function (string $file, array $sugar_config = []): array {
        if (!defined('sugarEntry')) {
            define('sugarEntry', true);
        }
        include $file;
        return is_array($sugar_config) ? $sugar_config : [];
    };

    $config = [];
    foreach ($config_files as $config_file) {
        if (file_exists($config_file)) {
            $config = $read_config($config_file, $config);
        }
    }
    $db_config = $config['dbconfig'] ?? [];
    if (empty($db_config['db_host_name']) || empty($db_config['db_name'])) {
        $output->writeln('  <error>Could not read database configuration from legacy/config.php.</error>');
        return false;
    }

    try {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $db_config['db_host_name'],
            $db_config['db_port'] ?: '3306',
            $db_config['db_name']
        );
        $pdo = new PDO($dsn, $db_config['db_user_name'] ?? '', $db_config['db_password'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (PDOException $e) {
        $output->writeln('  <error>Could not connect to the database: ' . $e->getMessage() . '</error>');
        return false;
    }

    $default_time_zone_name = $config['timezone'] ?? $config['default_timezone'] ?? 'UTC';
    try {
        $default_time_zone = new DateTimeZone($default_time_zone_name);
    } catch (Exception $e) {
        $default_time_zone = $utc;
    }

    $preference_query = $pdo->prepare(
        "SELECT contents FROM user_preferences WHERE assigned_user_id = ? AND category = 'global' AND deleted = 0"
    );
    $user_time_zones = [];
    $get_user_time_zone = function (?string $user_id) use ($preference_query, &$user_time_zones): ?DateTimeZone {
        if (empty($user_id)) {
            return null;
        }
        if (!array_key_exists($user_id, $user_time_zones)) {
            $user_time_zones[$user_id] = null;
            $preference_query->execute([$user_id]);
            $contents = $preference_query->fetchColumn();
            $preferences = $contents ? unserialize(base64_decode($contents), ['allowed_classes' => false]) : [];
            if (!empty($preferences['timezone'])) {
                try {
                    $user_time_zones[$user_id] = new DateTimeZone($preferences['timezone']);
                } catch (Exception $e) {
                    // Unknown zone in the preference - fall back to the next candidate.
                }
            }
        }
        return $user_time_zones[$user_id];
    };

    $placeholders = implode(', ', array_fill(0, count($repeat_types), '?'));
    $fixed_occurrences = 0;
    $fixed_series = [];
    $warnings = [];

    foreach ($tables as $table) {
        $parents_query = $pdo->prepare(
            "SELECT id, name, date_start, date_end, repeat_type, repeat_dow, assigned_user_id, created_by
            FROM {$table}
            WHERE (repeat_parent_id IS NULL OR repeat_parent_id = '')
                AND deleted = 0
                AND date_start IS NOT NULL
                AND BINARY repeat_type IN ({$placeholders})"
        );
        $parents_query->execute($repeat_types);
        $parents = $parents_query->fetchAll();

        $children_query = $pdo->prepare(
            "SELECT id, date_start, date_end FROM {$table}
            WHERE repeat_parent_id = ? AND deleted = 0 AND date_start IS NOT NULL"
        );
        $update_query = $pdo->prepare("UPDATE {$table} SET date_start = ?, date_end = ? WHERE id = ?");

        $pdo->beginTransaction();
        try {
            foreach ($parents as $parent) {
                $time_zone = $get_user_time_zone($parent['assigned_user_id'])
                    ?? $get_user_time_zone($parent['created_by'])
                    ?? $default_time_zone;
                $parent_start = new DateTime($parent['date_start'], $utc);
                $parent_local_start = (clone $parent_start)->setTimezone($time_zone);
                $parent_utc_date = new DateTime($parent_start->format('Y-m-d'), $utc);

                if (
                    in_array($parent['repeat_type'], $day_of_week_types, true)
                    && ($parent['repeat_type'] === 'every_weekday' || !empty($parent['repeat_dow']))
                    && $parent_local_start->format('Y-m-d') !== $parent_start->format('Y-m-d')
                ) {
                    $warnings[] = "{$table} {$parent['id']} ({$parent['name']}): starts near local midnight, "
                        . 'occurrences may be on the wrong weekday - check manually.';
                }

                $children_query->execute([$parent['id']]);
                $series_fixed = 0;
                foreach ($children_query->fetchAll() as $child) {
                    $child_start = new DateTime($child['date_start'], $utc);
                    if ($child_start->format($time_format) !== $parent_start->format($time_format)) {
                        continue;
                    }
                    $days = (int) $parent_utc_date->diff(new DateTime($child_start->format('Y-m-d'), $utc))->format('%r%a');
                    $new_start = (clone $parent_local_start)
                        ->modify("{$days} days")
                        ->setTime(
                            (int) $parent_local_start->format('H'),
                            (int) $parent_local_start->format('i'),
                            (int) $parent_local_start->format('s'),
                        )
                        ->setTimezone($utc);
                    if ($new_start == $child_start) {
                        continue;
                    }
                    $duration = empty($child['date_end'])
                        ? 0
                        : (new DateTime($child['date_end'], $utc))->getTimestamp() - $child_start->getTimestamp();
                    $new_end = (clone $new_start)->setTimestamp($new_start->getTimestamp() + $duration);
                    $update_query->execute([
                        $new_start->format($db_format),
                        empty($child['date_end']) ? null : $new_end->format($db_format),
                        $child['id'],
                    ]);
                    $series_fixed++;
                }

                if ($series_fixed > 0) {
                    $fixed_occurrences += $series_fixed;
                    $fixed_series[] = "{$table} {$parent['id']} ({$parent['name']}): {$series_fixed} occurrence(s), "
                        . "time zone {$time_zone->getName()}";
                }
            }
            $pdo->commit();
        } catch (Exception $e) {
            $pdo->rollBack();
            $output->writeln("  <error>Fixing {$table} failed, changes rolled back: " . $e->getMessage() . '</error>');
            return false;
        }
    }

    foreach ($warnings as $warning) {
        $output->writeln("  <comment>WARNING: {$warning}</comment>");
    }

    if ($fixed_occurrences === 0) {
        $output->writeln('  <info>No cyclic occurrences shifted by DST found. Skipping.</info>');
        return true;
    }

    $output->writeln("  <info>Fixed {$fixed_occurrences} occurrence(s) in " . count($fixed_series) . ' series:</info>');
    foreach ($fixed_series as $series) {
        $output->writeln("    - {$series}");
    }
    $output->writeln('  <comment>Resync the series above with external calendars (Teams, Outlook, Google) if they are synchronised.</comment>');

    $output->writeln('  Reindexing Elasticsearch (this may take several minutes depending on database size)...');
    exec('php ' . escapeshellarg($mint_cli) . ' elasticsearch:reindex 2>&1', $out, $code);
    foreach ($out as $line) {
        $output->writeln('    ' . $line);
    }
    if ($code !== 0) {
        $output->writeln('  <comment>WARNING: Elasticsearch reindex failed. Lists and search may show the old dates.</comment>');
        $output->writeln('  <comment>You can reindex manually by running: ./MintCLI elasticsearch:reindex</comment>');
        return true;
    }
    $output->writeln('  <info>Elasticsearch reindex completed successfully.</info>');

    return true;
};
