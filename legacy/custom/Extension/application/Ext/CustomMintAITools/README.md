# CustomMintAITools — the deployment layer

Files here belong to **this instance**: they are committed in the client's project repository and
are meant for turning tools off, narrowing who may use them, or swapping an implementation for a
deployment-specific one.

**Not the right place if you are shipping a package** — a package contributes to `MintAITools`
instead (the directory next to this one). This layer is read *after* it, so whatever you write here
overrides both the product's own tools and anything a package contributed.

Entries use the same shape as every other layer, on the same `$mint_ai_tools` array:

```php
// Turn a tool off for everyone — the agent and the MCP server alike.
unset($mint_ai_tools['execute_report']);

// Turn it off for the agent only; the MCP server still sees it.
$mint_ai_tools['delete_record']['used_by']['agents'] = false;

// Allow a tool the product restricts to other consumers. The tool must already exist in
// $mint_ai_tools (a built-in, or a package's earlier contribution) — naming one that does not
// exist yet creates a malformed entry with no 'object' key, logged as "does not implement
// ToolInterface" on every request.
$mint_ai_tools['get_module_names']['used_by']['agents'] = true;

// Replace the implementation with a deployment-specific one.
$mint_ai_tools['search_records']['object'] = new \Custom\AI\Tools\OurSearchRecordsTool();
```

Like every Extension Framework category, files here take effect only after Quick Repair and
Rebuild — the same rebuild that installing or updating the instance requires anyway.

The mechanism, the layer order and the `used_by` map are documented in
`legacy/include/AI/README.md`.
