# Module Loader — manifest version and dependency rules

## Version constraint: `acceptable_minthcm_versions`

A package declares which MintHCM versions it may be installed on through a single manifest key:

```php
$manifest = [
    'type' => 'module',
    'acceptable_minthcm_versions' => [
        'exact_matches' => ['4.3.2.2'],
        'regex_matches' => ['^4\.3\..*$'],
    ],
];
```

- The value is compared against `$minthcm_version` from `legacy/minthcm_version.php` — the real
  product version.
- `exact_matches` and `regex_matches` are OR-ed: one match is enough.
- **A package that does not declare the key carries no version requirement and installs anywhere.**

The check runs on both installation paths, which are implemented separately:

- `legacy/ModuleInstall/PackageManager/PackageManager.php` — Module Loader UI
  (`upload.php` → `UpgradeWizardCommon::validate_manifest()`),
- `legacy/modules/UpgradeWizard/uw_utils.php` — silent upgrade (`silentUpgrade_step1.php`,
  `silentUpgrade_dce_step1.php`).

### Removed keys

`acceptable_sugar_versions` and `acceptable_suitecrm_versions` are **no longer honoured**. A manifest
may still contain them — they are simply ignored, exactly as if the package declared no version
constraint at all. Nothing rejects a package because of them, and nothing rejects a package for
declaring none of the three keys.

They were removed because neither described the product being installed onto:

- `$sugar_version` is a frozen historical stub (`'6.5.25'`, never bumped), so any constraint aimed at
  a real version could never match it and blocked installation unconditionally;
- `$suitecrm_version` describes the SuiteCRM underneath, whose version line moves independently of
  MintHCM's — an imprecise proxy, and a redundant one once a native key exists.

## Dependencies

A package may require other packages to be installed first:

```php
$manifest['dependencies'] = [
    ['id_name' => 'some_installed_package', 'version' => '1.1.0'],
];
```

`id_name` matches the `installdefs['id']` the required package registered in `upgrade_history`;
`version` is the **minimum** acceptable version.

A dependency is satisfied when the installed version is **equal to or newer than** the required one.
Requiring `1.1.0` is therefore satisfied by an installed `1.1.0`, `1.2.0` or `2.0.0`, and unsatisfied
by `1.0.9`.

`UpgradeHistory::checkDependencies()` follows SugarCRM (`getListNotInstalledDependencies()`):

- only `upgrade_history` entries with status `installed` count;
- versions are compared with PHP `version_compare()` after stripping leading lowercase `v`
  characters, without padding missing parts — `1.2` is older than `1.2.0` and `1.5` older than
  `1.5.2`, `1.0.0-beta` and `1.0.0rc1` are older than `1.0.0`, `v1.2.0` equals `1.2.0`; a version
  given as a number in `manifest.php` is cast to a string first, so `1.10` becomes `1.1` — quote
  versions;
- an entry without `id_name` or `version` is skipped and does not block the installation — `empty()`
  decides, so `'version' => '0'` counts as missing too;
- a disabled package (`enabled = 0`) still satisfies a dependency.

MintHCM additionally skips an entry that is not an array, or whose `id_name` / `version` is not a
scalar, and logs every skipped entry as a warning (on each Module Loader page that lists the package).

> SuiteCRM 7 and 8 still pass the installed and required versions to `is_right_version_greater()` in
> the wrong order, so there a package depending on `1.1.0` is blocked on a system that has `1.2.0`.
