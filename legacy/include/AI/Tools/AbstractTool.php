<?php

namespace MintHCM\AI\Tools;

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

use MintHCM\AI\Tools\Config\ToolConfig;
use MintHCM\AI\Tools\Exceptions\ModuleNotAllowedException;
use SuiteCRM\Utility\SiteUrl;

/**
 * Shared base for AI tool implementations. Owns the bits that MCP previously
 * had on AbstractMCPTool: ACL enforcement, deployment-wide blacklist, record
 * URL helpers.
 *
 * Concrete tools extend this class AND implement ToolInterface (declare
 * getName(), getSchema(), execute()).
 */
abstract class AbstractTool
{
    private ?ToolConfig $config = null;

    /**
     * Lazy accessor — Sugar's Administration store isn't available until the
     * legacy bootstrap has run, but we still want tool classes to be
     * constructable (e.g. during registry assembly).
     */
    protected function config(): ToolConfig
    {
        if ($this->config === null) {
            $this->config = ToolConfig::getInstance();
        }
        return $this->config;
    }

    /**
     * Enforces ACL + admin-configured blacklist for a module access.
     *
     * Reuses the existing `mcp_settings_blacklist` deployment setting so the
     * same restriction list governs both the agent loop and the MCP server.
     */
    protected function checkPermissions(string $module, string $acl_action = 'list'): bool
    {
        global $current_user;

        if (!$current_user || !$current_user->id) {
            throw new \RuntimeException('User not authenticated');
        }

        $blacklist = array_filter(array_map('trim', explode(',', (string) $this->config()->get('blacklist'))));

        if (in_array($module, $blacklist, true)) {
            throw new ModuleNotAllowedException("Access to module '{$module}' is not allowed by blacklist.");
        }

        if (!\ACLController::checkAccess($module, $acl_action, true, 'module', true)) {
            throw new ModuleNotAllowedException("Insufficient permissions for module: {$module}");
        }

        return true;
    }

    /**
     * Enforces record-level ACL (owner / Security Groups and bean `ACLAccess()`
     * overrides) for a concrete record. Complements checkPermissions(), which
     * is only a module-level gate and lets Owner/Group roles through for any
     * record of the module.
     */
    protected function assertRecordAccess(\SugarBean $bean, string $acl_action): void
    {
        if ($bean->ACLAccess($acl_action)) {
            return;
        }

        $module_name = (string) $bean->module_name;
        if (empty($bean->id)) {
            throw new ModuleNotAllowedException("Insufficient permissions to create a record in module: {$module_name}");
        }

        throw new ModuleNotAllowedException("Insufficient permissions for '{$acl_action}' on record {$bean->id} in module: {$module_name}");
    }

    /**
     * Loads and authorizes the record on the far side of a link before it is
     * linked or unlinked. The module is taken from the relationship (the one
     * Link2 loads), not from the link vardef, which can name a different module.
     * When the relationship is stored on the related record (one-to-many with the
     * focus on the LHS side), link/unlink rewrites its foreign key and re-saves it,
     * so 'edit' is required on it instead of 'view'.
     */
    protected function loadRelatedRecordForLinkChange(\Link2 $link, string $related_id): \SugarBean
    {
        $related_module = (string) $link->getRelatedModuleName();
        if ($related_module === '') {
            throw new \InvalidArgumentException('Relationship has unresolved related module. Use get_module_fields and choose a relationship from linkable_relationships.');
        }
        $this->checkPermissions($related_module, 'view');

        $related_bean = \BeanFactory::getBean($related_module, $related_id);
        if (!$related_bean || empty($related_bean->id)) {
            throw new \RuntimeException("Related record with ID {$related_id} not found in module {$related_module}.");
        }

        $writes_related = $link->getRelationshipObject() instanceof \One2MBeanRelationship && $link->getSide() == REL_LHS;
        $this->assertRecordAccess($related_bean, $writes_related ? 'edit' : 'view');

        return $related_bean;
    }

    protected function getRecordUrl(string $module_name, string $id): string
    {
        global $sugar_config;
        if (!isset($sugar_config['site_url'])) {
            return '';
        }

        return SiteUrl::build('#/modules/' . $module_name . '/DetailView/' . $id);
    }

    /**
     * Convenience for tools to return a successful ToolResult with an optional
     * structured payload appended as JSON for the model to consume.
     *
     * @param array<string, mixed> $payload
     */
    protected function successResult(string $message, array $payload = []): ToolResult
    {
        $text = $message;
        if ($payload !== []) {
            $encoded = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
            if (is_string($encoded)) {
                $text .= "\n\n" . $encoded;
            }
        }
        return new ToolResult(true, $text, null, $payload !== [] ? $payload : null);
    }

    protected function errorResult(string $message): ToolResult
    {
        return ToolResult::fail($message);
    }

    protected function handleExecutionException(\Throwable $e): ToolResult
    {
        if ($e instanceof \InvalidArgumentException) {
            return $this->errorResult($e->getMessage());
        }

        $class_name = static::class;
        $short_class_name = str_contains($class_name, '\\')
            ? (string) substr($class_name, (int) strrpos($class_name, '\\') + 1)
            : $class_name;

        return $this->errorResult($short_class_name . ': ' . $e->getMessage());
    }
}
