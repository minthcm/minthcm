# Web Server Security

The web root of a MintHCM instance is the repository checkout itself. Next to the public entry points
(`vue/dist`, `api/`, `legacy/`, `mcp/`) it contains files that must never be served: the `.git/` repository,
environment files with secrets (`docker/.env`, `vue/.env`), sources, dependency manifests, logs, development
directories and the web installer. The web server must deny them — "deny by default" for everything that is not
meant to be public.

## Apache (`.htaccess`)

The root `.htaccess` is generated from `legacy/MintCLI/src/Assets/.htaccess`. Its security block is not written
in the template by hand: the placeholder line `# __MINTHCM_SECURITY_RULES__` is replaced with the rules returned
by `MintHCM\MintCLI\Htaccess\HtaccessSecurityRules` — the single source of truth for the rule list.

The rules are `RedirectMatch 404` (mod_alias) directives, not `RewriteRule`:

- `legacy/` and `mcp/` have their own `.htaccess` with `RewriteEngine On`, and Apache does not apply the parent's
  rewrite rules in such directories. mod_alias configuration is merged into subdirectories, so one block in the
  root file covers the whole tree.
- `RedirectMatch` matches the full URL path, so directory rules are anchored with the instance base path
  (`RewriteBase`); `/+` also matches repeated slashes, which older Apache versions (or `MergeSlashes Off`) do
  not collapse. File-name and extension rules are base-path independent.
- Blocked paths answer 404, which does not reveal that a file exists. `*.md` files keep the older
  `<FilesMatch> Require all denied` rule (403); `.ht*` files are denied by Apache's default configuration.

What is blocked:

| Rule | Covers |
|---|---|
| `/\.(?!well-known(/\|$))` | dotfiles and dot-directories at any level (`.git/`, `.env`, `.gitlab-ci.yml`, `.claude/`, `.ai/`), except `.well-known` |
| `^/+<base>/+(docker\|tests\|scripts\|upgrade\|install\|kanban\|releaseNotes)(/\|$)` | development and maintenance directories, the web installer |
| `^/+<base>/+MintCLI$` | the CLI entry script |
| `^/+<base>/+vue/+(?!dist(/\|$))` | Vue sources (only the built `vue/dist` is public) |
| `^/+<base>/+mcp/+((vendor\|Auth\|Capabilities\|Server)(/\|$)\|apps/+(?!dist(/\|$)))` | MCP server internals and app sources |
| `^/+<base>/+legacy/+(vendor/+composer\|upload\|custom/+blowfish\|cache/+diagnostic)(/\|$)` | legacy package metadata, uploaded files (served through `entryPoint=download`), encryption keys, diagnostics |
| `(?i)/(composer\.(json\|lock)\|package(-lock)?\.json\|installed\.json\|upgrade\.state\.json\|phpunit\.xml\|phpstan(-baseline)?\.neon\|tsconfig\.json\|sonar-project\.properties\|skills-lock\.json)$` | dependency manifests, tool configs and the interrupted-upgrade state file at any level |
| `(?i)\.(env\|log\|lock\|sql\|sh\|bak\|swp\|un~\|neon\|ini)$` | environment files, logs, dumps, scripts, backups at any level |

Directory listing is switched off with `Options -Indexes` (part of the same rule set, so the upgrade adds it too).
It requires `AllowOverride Options` (already needed by the template's `Options +SymLinksIfOwnerMatch`); on a host
that allows only selected options (`AllowOverride Options=…` without `Indexes`) Apache answers 500 — remove the line
there and switch listing off in the vhost instead.

`legacy/upload`, `legacy/custom/blowfish` and `legacy/cache/diagnostic` are usually answered with 403 by the older
rules in the generated `legacy/.htaccess` (subdirectory rules are applied first); the root rules cover them when
that file is missing or incomplete.

### Fresh installation

`HtaccessService::setupApplicationHtaccess()` renders the template with the rules for the installation base path.
Before installation, `index.php` writes a bootstrap `.htaccess` with the base-path independent rules and relative
`RewriteRule` equivalents of the root directory rules (`docker/`, `tests/`, …, `MintCLI`, Vue sources) — without
`install/`, which must stay reachable for the installer. The `mcp/` and `legacy/` subtree rules are not part of the
bootstrap (rewrite rules do not reach directories with their own `RewriteEngine`); they apply from the end of the
installation.

### Upgrade — additive synchronization

Existing instances may have an `.htaccess` changed by the administrator, so it is never regenerated:

- `./MintCLI htaccess:sync` appends the rules missing from the root `.htaccess` (a rule is present when an
  identical line exists). Existing lines are never changed or removed; the file is backed up to
  `.htaccess.bak.<timestamp>` before it is written. A second run changes nothing.
- `./MintCLI upgrade` runs the same synchronization as the `sync_htaccess` step on every upgrade, after the
  version scripts (which may regenerate the file). An upgrade to 4.3.7 still runs the command of the previous version, so
  `upgrade/4.3.7/post_upgrade/01_sync_htaccess_security_rules.php` calls `htaccess:sync` in a new process.
- No root `.htaccess` (e.g. nginx) or no `RewriteBase` → a warning with manual steps, nothing is written.

Logic lives in MintCLI: `HtaccessSecurityRules` (data) → `HtaccessRuleSynchronizer` (pure string logic, unit
tested in `api/tests/unit/MintCLI/`) → `HtaccessService::syncSecurityRules()` (file I/O, backup, result report).

## Web installer lock

`install/InstallManager.php` answers 404 for every installer endpoint when `InstallLock::isLocked()` is true:

- no `legacy/config.php` → unlocked (fresh checkout);
- installation in progress (`install/assets/status.json` reports a step before the last one, no error, updated
  within the last hour) → unlocked, because `config.php` is written in the middle of the installation;
- recently failed installation (a step before the last one **with** an error, within the last hour) → only
  `install/status` answers, so the UI shows the error instead of "completed"; every other endpoint is 404;
- otherwise locked unless `$sugar_config['installer_locked']` (from `config.php` / `config_override.php`) is
  explicitly `false`. A missing flag locks the installer.

To run the installer again on an installed instance, set `'installer_locked' => false` in `legacy/config.php`.

## nginx

nginx does not read `.htaccess`, so instances served by nginx get no automatic protection — add equivalent rules
to the server block, **before** the PHP and static file locations (the first matching regex location wins).
Replace `/` in the anchored rules with the base path when MintHCM is installed in a subdirectory.

```nginx
location ~ /\.(?!well-known(/|$)) { return 404; }
location ~ ^/(docker|tests|scripts|upgrade|install|kanban|releaseNotes)(/|$) { return 404; }
location = /MintCLI { return 404; }
location ~ ^/vue/(?!dist(/|$)) { return 404; }
location ~ ^/mcp/((vendor|Auth|Capabilities|Server)(/|$)|apps/(?!dist(/|$))) { return 404; }
location ~ ^/legacy/(vendor/composer|upload|custom/blowfish|cache/diagnostic)(/|$) { return 404; }
location ~* /(composer\.(json|lock)|package(-lock)?\.json|installed\.json|upgrade\.state\.json|phpunit\.xml|phpstan(-baseline)?\.neon|tsconfig\.json|sonar-project\.properties|skills-lock\.json)$ { return 404; }
location ~* \.(env|log|lock|sql|sh|bak|swp|un~|neon|ini|md)$ { return 404; }
autoindex off;
```

Keep this list in sync with `HtaccessSecurityRules` when rules change.
