<?php

namespace MintHCM\AI\Tools\Registration;

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

use MintHCM\AI\Tools\ToolInterface;


final class AiToolsLoader
{
    private const PACKAGES_FILE = 'custom/application/Ext/MintAITools/mintaitools.ext.php';

    private const PROJECT_FILE = 'custom/application/Ext/CustomMintAITools/custom_mintaitools.ext.php';

    /**
     * Builds the tool set from three layers, read in this order: the product's own tools, then
     * whatever installed packages contributed to MintAITools, then the deployment's own file in
     * CustomMintAITools. Every layer sees the array the layers below it produced and may override,
     * narrow, replace or unset any entry, so the deployment always has the last word.
     *
     * @param string|null $target        Identifier of the product asking, used to filter
     *                                   contributions that declared a 'used_by' map. Null
     *                                   means "everything, unfiltered" (backward compatibility).
     * @param string|null $instance_root Instance directory to read the compiled files from.
     *                                   Defaults to this installation; a caller passes it only
     *                                   to point the loader at a different tree, which in
     *                                   practice means the unit tests.
     * @return list<ToolInterface>
     */
    public static function load(?string $target = null, ?string $instance_root = null): array
    {
        /** @var array<int|string, mixed> $mint_ai_tools filled by each layer in turn */
        $mint_ai_tools = [];

        // Layer 1 — the product's own tools. A failure here is a product defect, not third-party
        // code, so it is deliberately not caught: better a loud error than a half-loaded catalog.
        // Being ordinary product code, it also means Quick Repair is irrelevant to this layer.
        require __DIR__ . '/tools.php';

        $root = $instance_root ?? dirname(__DIR__, 4);

        $mint_ai_tools = self::loadCompiledLayer($root . '/' . self::PACKAGES_FILE, $mint_ai_tools, self::PACKAGES_FILE);
        $mint_ai_tools = self::loadCompiledLayer($root . '/' . self::PROJECT_FILE, $mint_ai_tools, self::PROJECT_FILE);

        $tools = [];
        foreach ($mint_ai_tools as $key => $contribution) {
            [$tool, $used_by] = self::unwrap($contribution);

            // Validation and filtering run once, on the result of all three layers.
            if (!$tool instanceof ToolInterface) {
                if (isset($GLOBALS['log'])) {
                    $GLOBALS['log']->fatal(
                        'AiToolsLoader: skipping a contribution that does not implement '
                        . ToolInterface::class . ' (' . get_debug_type($tool) . ').'
                    );
                }

                continue;
            }

            if (is_string($key) && $tool->getName() !== $key) {
                if (isset($GLOBALS['log'])) {
                    $GLOBALS['log']->warning(
                        "AiToolsLoader: contribution key '{$key}' does not match its tool's "
                        . "getName() '{$tool->getName()}'. The key is what other contributions "
                        . 'override by, so this mismatch is a diagnostic, not a blocker.'
                    );
                }
            }

            // load(null) means "everything, unfiltered".
            if ($target !== null && !self::isAvailableTo($used_by, $target)) {
                continue;
            }

            $tools[] = $tool;
        }

        return $tools;
    }

    /**
     * Runs one compiled layer on top of what the layers below it built. The file is Quick Repair
     * output, so it can carry code from a package or a deployment that this product never saw:
     * on any error the layer is discarded whole and the registry falls back to the state it had
     * before, rather than ending up half-applied.
     *
     * @param array<int|string, mixed> $mint_ai_tools what the layers below produced; the required
     *                                                file mutates this very variable
     * @param string                   $label         instance-relative path, for the log
     * @return array<int|string, mixed>
     */
    private static function loadCompiledLayer(string $file, array $mint_ai_tools, string $label): array
    {
        if (!is_file($file)) {
            return $mint_ai_tools;
        }

        $fallback = $mint_ai_tools;

        try {
            require $file;
        } catch (\Throwable $error) {
            if (isset($GLOBALS['log'])) {
                $GLOBALS['log']->fatal(
                    'AiToolsLoader: contributions in ' . $label . ' could not be loaded and were '
                    . 'skipped — ' . get_class($error) . ': ' . $error->getMessage()
                );
            }

            return $fallback;
        }

        return $mint_ai_tools;
    }

    /**
     * @param mixed  $used_by null, a map of identifier => bool, or (invalid) a list
     * @param string $target  identifier of the product asking, never null here
     */
    private static function isAvailableTo(mixed $used_by, string $target): bool
    {
        if ($used_by === null || $used_by === []) {
            return true;
        }

        if (!is_array($used_by) || array_is_list($used_by)) {
            if (isset($GLOBALS['log'])) {
                $GLOBALS['log']->fatal(
                    "AiToolsLoader: 'used_by' must be a map of identifier => bool, not a list "
                    . '(e.g. [\'mcp\']) — the same values mean something different as a list and '
                    . 'as a map, so the contribution was skipped rather than guessed at.'
                );
            }

            return false;
        }

        return ($used_by[$target] ?? $used_by['*'] ?? true) === true;
    }

    /**
     * @return array{0: mixed, 1: mixed} the tool (or whatever was contributed, for the caller to
     *                                   reject) and its raw 'used_by' value (null when absent)
     */
    private static function unwrap(mixed $contribution): array
    {
        if (is_array($contribution) && array_key_exists('object', $contribution)) {
            return [$contribution['object'], $contribution['used_by'] ?? null];
        }

        return [$contribution, null];
    }
}
