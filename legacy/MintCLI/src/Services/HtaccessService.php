<?php

namespace MintHCM\MintCLI\Services;

use MintHCM\MintCLI\Htaccess\HtaccessRuleSynchronizer;
use MintHCM\MintCLI\Htaccess\HtaccessSecurityRules;

#[\AllowDynamicProperties]
class HtaccessService
{
    const INSTANCE_DIR = './legacy';
    const CLI_DIR = './legacy/MintCLI/src';
    const ROOT_HTACCESS = './.htaccess';
    const SECURITY_RULES_PLACEHOLDER = '# __MINTHCM_SECURITY_RULES__';

    const SYNC_ADDED = 'added';
    const SYNC_UP_TO_DATE = 'up_to_date';
    const SYNC_SKIPPED = 'skipped';
    const SYNC_FAILED = 'failed';

    public function setupLegacyHtaccess($basePath)
    {
        $basePath = $basePath == '/' ? '/legacy' : $basePath . '/legacy';
        $originalHtaccess = file_get_contents(self::INSTANCE_DIR . '/.htaccess');
        $pattern = '/RewriteBase .*?\n/i';
        $replacement = "RewriteBase $basePath\n";
        $htaccess = preg_replace($pattern, $replacement, $originalHtaccess);
        file_put_contents(self::INSTANCE_DIR . '/.htaccess', $htaccess);
    }

    public function setupApplicationHtaccess($basePath)
    {
        $htaccessTemplate = file_get_contents(self::CLI_DIR . '/Assets/.htaccess');
        $htaccess = str_replace(
            ['__BASE_PATH__', self::SECURITY_RULES_PLACEHOLDER],
            [$basePath, (new HtaccessSecurityRules())->renderRootRules($basePath)],
            $htaccessTemplate
        );
        file_put_contents(self::ROOT_HTACCESS, $htaccess);
    }

    /**
     * Appends the required security rules missing from the existing root .htaccess. Existing lines are
     * never changed or removed; the file is backed up before it is written.
     *
     * @return array{status: string, added: string[], message: string, backup: string}
     */
    public function syncSecurityRules(): array
    {
        $result = ['status' => self::SYNC_SKIPPED, 'added' => [], 'message' => '', 'backup' => ''];

        if (!file_exists(self::ROOT_HTACCESS)) {
            $result['message'] = 'No root .htaccess found (e.g. nginx). Apply the rules from the "Web server security" documentation manually.';
            return $result;
        }

        $content = @file_get_contents(self::ROOT_HTACCESS);
        if ($content === false) {
            $result['status'] = self::SYNC_FAILED;
            $result['message'] = 'Could not read the root .htaccess.';
            return $result;
        }
        $synchronizer = new HtaccessRuleSynchronizer();
        $base_path = $synchronizer->detectBasePath($content);
        if ($base_path === null) {
            $result['message'] = 'Could not read RewriteBase from the root .htaccess. Add the security rules manually (see the "Web server security" documentation).';
            return $result;
        }

        $missing = $synchronizer->missingRules($content, (new HtaccessSecurityRules())->getRootRules($base_path));
        if (empty($missing)) {
            $result['status'] = self::SYNC_UP_TO_DATE;
            $result['message'] = 'Root .htaccess already contains all security rules.';
            return $result;
        }

        $backup = self::ROOT_HTACCESS . '.bak.' . date('YmdHis');
        if (!@copy(self::ROOT_HTACCESS, $backup)) {
            $result['status'] = self::SYNC_FAILED;
            $result['message'] = "Could not back up the root .htaccess to {$backup}.";
            return $result;
        }
        if (file_put_contents(self::ROOT_HTACCESS, $synchronizer->appendRules($content, $missing)) === false) {
            $result['status'] = self::SYNC_FAILED;
            $result['message'] = 'Could not write the root .htaccess.';
            return $result;
        }

        $result['status'] = self::SYNC_ADDED;
        $result['added'] = $missing;
        $result['backup'] = $backup;
        $result['message'] = count($missing) . ' security rule(s) added to the root .htaccess.';
        return $result;
    }
}
