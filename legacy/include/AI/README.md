# AI tools — how a tool gets registered

Every AI tool in MintHCM is one entry in a `$mint_ai_tools` array, loaded by
`MintHCM\AI\Tools\Registration\AiToolsLoader`. There is no hardcoded catalog: adding, removing
or retargeting a tool is a change to one file.

```
include/AI/Tools/Registration/tools.php                 ← layer 1: the product's own tools
        │  loaded first, unconditionally
        ▼
custom/Extension/application/Ext/MintAITools/*.php      ← layer 2 source: packages
        │  Quick Repair and Rebuild
        ▼
custom/application/Ext/MintAITools/mintaitools.ext.php  ← compiled, loaded second
        │
        ▼
custom/Extension/application/Ext/CustomMintAITools/*.php    ← layer 3 source: this deployment
        │  Quick Repair and Rebuild
        ▼
custom/application/Ext/CustomMintAITools/custom_mintaitools.ext.php  ← compiled, loaded last
        │  MintHCM\AI\Tools\Registration\AiToolsLoader::load($target)
        └─ McpToolRegistryFactory::create()  → MCP server (target 'mcp')
```

## Where tools come from, and in what order

Three layers feed the same `$mint_ai_tools` array, always in this order:

| # | Layer | Read from | Who writes it | Needs a rebuild |
|---|-------|-----------|---------------|-----------------|
| 1 | Product | `include/AI/Tools/Registration/tools.php` | MintHCM itself | no |
| 2 | Packages | `custom/application/Ext/MintAITools/mintaitools.ext.php` | an installed package | yes |
| 3 | Deployment | `custom/application/Ext/CustomMintAITools/custom_mintaitools.ext.php` | this instance's project repo | yes |

1. **The product's own tools** ship as part of the product, not through the Extension Framework,
   so they need no rebuild: they are there the moment the code is. A failure here is a defect in
   the product, and is allowed to fail loudly rather than being swallowed.
2. **Package contributions** are assembled by Quick Repair and Rebuild from every file a package
   dropped into `custom/Extension/application/Ext/MintAITools/`.
3. **Deployment overrides** are assembled the same way from
   `custom/Extension/application/Ext/CustomMintAITools/` — files committed in the client's project
   repository, for turning a tool off or narrowing it on this instance only.

The order is fixed **in the loader's code**, not by filenames or compilation order, so each layer
can see and safely overwrite what the layers below it left: a package can override the product,
and the deployment has the last word over both. Two files *within* one layer — two packages, say —
still land in `dir()->read()` order, which is not sorted and not guaranteed; there is no dedicated
conflict rule for that case, exactly as in any other Extension Framework category.

## The shape of an entry

```php
$mint_ai_tools['<getName()>'] = [
    'object' => new \Acme\AI\Tools\SendKudosTool(),
    'used_by' => [ /* optional, see below */ ],
];
```

- **The key must equal the tool's own `getName()`.** The key is what a later contribution
  overwrites by, so a mismatch is logged as a `warning` — the entry still loads, under the name
  `getName()` reports, but the key is now useless for anyone trying to override it.
- **`used_by` is a map of `identifier => bool`, not a list.** The lookup is
  `used_by[$target] ?? used_by['*'] ?? true`. `'*'` is the reserved default for identifiers the
  map does not name.

  ```php
  'used_by' => ['agents' => false]               // every consumer, except 'agents'
  'used_by' => ['*' => false, 'mcp' => true]     // closed list: nobody but 'mcp'
  // no 'used_by' key at all                     // every consumer — what every built-in does
  ```

  A **list** (`['mcp']`, sequential integer keys) is a contract violation, not a value the loader
  guesses at: the same array means "only mcp" as a list and "every consumer, since 'mcp' is
  truthy" as a map, so the two shapes cannot be reconciled. A list is logged as `fatal` and the
  whole contribution is skipped. This only applies when a caller asks with a real target;
  `AiToolsLoader::load(null)` returns everything unfiltered, list included, for backward
  compatibility with a caller written before any product asked for a subset.
- A bare `ToolInterface` instance with no wrapping array is also accepted, and is always
  available to every consumer.

## Adding a tool from a package

Implement `MintHCM\AI\Tools\ToolInterface` (see `Tools/Implementations/` for sixteen worked
examples), then drop one file into `custom/Extension/application/Ext/MintAITools/`:

```php
<?php

if (!defined('sugarEntry') || !sugarEntry) {
    die('Not A Valid Entry Point');
}

require_once 'custom/Acme/AI/Tools/SendKudosTool.php';

$mint_ai_tools['send_kudos'] = [
    'object' => new \Acme\AI\Tools\SendKudosTool(),
];
```

`require_once` here takes a path relative to the instance directory, not `__DIR__` — the
compiled file is required from the instance root. The `copy` section of the package's manifest
places the file, and it is live as soon as the instance has been rebuilt — no administrator has
to approve anything, and there is no allow-list of permitted extensions.

## Overriding a tool from a higher layer

A layer can touch the entries the layers below it left, with ordinary PHP — the array is already
populated by the time its file runs:

```php
$mint_ai_tools['get_module_names']['used_by']['agents'] = true; // narrow, widen or otherwise touch a key
$mint_ai_tools['delete_record']['used_by']['agents'] = false;  // product allows everyone; forbid agents
$mint_ai_tools['search_records']['object'] = new MyOwnSearchRecords(); // swap the implementation
unset($mint_ai_tools['sum_records']);                          // remove it for every consumer
```

The same four operations are available to a package (layer 2) and to a deployment (layer 3); only
the directory the file goes into differs. Each of them touches only its own key, so narrowing a
tool for one product does not affect anyone else's. There is no second table and no separate
"policy" shape — it is the same array, the same entry, ordinary PHP.

**`unset()` and `used_by` are not interchangeable.** `unset()` removes the tool for *every*
consumer — the agent and the MCP server alike. To take it away from one consumer only, set that
consumer's key to `false` and leave the entry in place.

## Turning a tool off for one deployment

A client may need a tool gone on their instance alone: too destructive for their process, an
integration they do not use, a report they do not want an agent running. That is layer 3 — a file
in `custom/Extension/application/Ext/CustomMintAITools/`, committed in the project repository:

```php
unset($mint_ai_tools['execute_report']);                       // gone for everyone here
$mint_ai_tools['delete_record']['used_by']['agents'] = false;  // gone for the agent; MCP keeps it
```

It is read after packages, so it also overrides anything a package set up — including a package
that deliberately enabled a tool for its own product. Like every Extension Framework category it
takes effect after Quick Repair and Rebuild, which installing or updating the instance requires
anyway.

## Asking for a tool set as a new product

Call `AiToolsLoader::load('<your-identifier>')` directly. The core does not know your
identifier — it never validates or enumerates them — so any string is legitimate. MintHCM's own
MCP server does exactly this internally, through `McpToolRegistryFactory::create()`, with the one
identifier the core product knows about: `McpToolRegistryFactory::TARGET` (`'mcp'`).

## Resilience

- **No compiled file yet for a layer** (a fresh install, or before the first Quick Repair and
  Rebuild): not an error. The product's own tools are always available — they never depended on
  a compiled file — and each missing layer is simply skipped.
- **A broken layer** (a class it requires no longer exists, a fatal in its constructor): that
  layer is discarded whole for the request and the array falls back to what the layers *below* it
  produced, so nothing ends up half-applied. The failure is logged as `fatal`, naming the file.
  A broken package never takes the product's tools down with it, and a broken deployment file
  never takes down the packages' or the product's.
- **An object that does not implement `ToolInterface`**: skipped, logged as `fatal`.
- **A key that does not match its tool's `getName()`**: the entry still loads under the name
  `getName()` reports; the mismatch is logged as a `warning`, since the key is only a contract
  for future overrides, not for the tool's identity.
- **`used_by` given as a list instead of a map**: the entry is skipped entirely, logged as
  `fatal`, when a caller asked with a real target. `load(null)` bypasses this check.

## Note for anyone who called the old API

- `DefaultToolRegistryFactory::catalog()` and `DefaultToolRegistryFactory::create(ToolTarget $target)`
  are gone. There is no static list of tool classes any more, and the core no longer models
  products it does not ship — the enum `MintHCM\AI\Tools\Enums\ToolTarget` has been removed.
- MintHCM's own MCP server now builds its registry with `MintHCM\AI\Tools\McpToolRegistryFactory::create(?string $instance_root = null): ToolRegistry` —
  no target parameter, because `'mcp'` is the only target the core product itself has.
- Any other product installed on top of MintHCM calls `AiToolsLoader::load(?string $target = null, ?string $instance_root = null): array`
  directly, passing its own identifier as a plain string.
