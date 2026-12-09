# MintAITools — the package layer

Files here come from **installed packages**: a package adds its own tools, or overrides the
product's, by shipping a file into this directory. The product itself contributes nothing here —
its tools live in `legacy/include/AI/Tools/Registration/tools.php` and load before this layer.

**Not the right place for a single deployment** — a client-specific change belongs in
`CustomMintAITools` (the directory next to this one), which is read after this one and therefore
wins over it.

Entries use the same shape as every other layer, on the same `$mint_ai_tools` array: keyed by the
tool's own `getName()`, carrying `'object'` and an optional `'used_by'` map.

Like every Extension Framework category, files here take effect only after Quick Repair and
Rebuild — the same rebuild that installing or updating a package requires anyway.

The mechanism, the layer order and the `used_by` map are documented in
`legacy/include/AI/README.md`.
