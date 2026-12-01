# Audit (Change Log)

The Vue frontend shows the change log of a record in a popup (`MintPopupAudit`). The data comes from a generic, module-independent endpoint that reads the module's `{table}_audit` table.

## Endpoint

```
GET /api/{Module}/{id}/audit?page=1&paginate_by=10&sort_by=date_created&sort_order=desc
```

Declared once in `app/Routes/modules/module.php` (route key `audit`), so it exists for every module; the module prefix comes from the route. Handled by `MintHCM\Api\Controllers\AuditController::getAuditLog()`.

| Query param | Default | Notes |
|---|---|---|
| `page` | `1` | 1-based |
| `paginate_by` | `list_max_entries_per_subpanel` or `10` | max `100` |
| `sort_by` | `date_created` | whitelist: `date_created`, `field_name` (ordered by the field's displayed label, case-insensitive), `created_by` (user login) |
| `sort_order` | `desc` | `asc` / `desc` |

Sorting by `field_name` follows the labels the user sees (translated, case-insensitive, byte-wise comparison); entries of fields that no longer exist in the vardefs sort first when ascending and last when descending. Invalid values fall back to the defaults (`AuditQuery`), unknown params are rejected with `400` by the params middleware. Ties are broken by the audit row id, so paging is stable.

### Access

Mirrors the legacy "View Change Log" link: the bean-level `ACLAccess('view')` check on the record (see [Sidepanel Endpoints](./16-sidepanel.md#per-record-access-check)) and `is_AuditEnabled()` on the module.

| Status | Meaning |
|---|---|
| `200` | entries returned |
| `400` | auditing is not enabled for the module |
| `401` | not authenticated |
| `403` | no view access to the record |
| `404` | record does not exist |

Like legacy, there is no field-level ACL and related record names are resolved without a per-record ACL check.

### Response

```json
{
  "items": [
    {
      "id": "…",
      "field_name": "reports_to_name",
      "field_label": "Reports to",
      "data_type": "relate",
      "before": null,
      "after": "Robert Kwiatkowski",
      "before_display": null,
      "after_display": null,
      "created_by": "1",
      "created_by_name": "admin",
      "date_created": "2026-10-09 11:48:26"
    }
  ],
  "total": 14,
  "page": 1,
  "paginate_by": 10
}
```

- `before` / `after` are raw audit values (`*_value_text` for `text` / `multienum`, otherwise `*_value_string`); the frontend formats them with the field system, exactly as on the record.
- `before_display` / `after_display` are filled only for ID fields that point to another record (`relate` vardefs via `id_name`, plus the legacy generic map: `assigned_user_id`, `contact_id`, `fixed_in_release`, `found_in_release`) — the API replaces the ID with the record name; `null` means "use the raw value".
- `field_label` is the translated label of the field (trailing colon removed); a field that no longer exists in vardefs keeps its technical name.
- `created_by_name` is the user's login (as in legacy), `Unknown` for a deleted user.
- `date_created` is the stored UTC value — the frontend converts it to the user's format and time zone.

The module data returned by `GET /api/{Module}/init` carries `audited: boolean`, which the frontend uses to hide the action in modules without auditing.

## Structure and extensibility

Logic lives in `MintHCM\Lib\Audit` (`api/lib/Audit/`), the controller only orchestrates (params → ACL → service → JSON):

| Class | Responsibility |
|---|---|
| `AuditQuery` | normalizes paging/sorting params, SQL column whitelist |
| `AuditLogService` | reads entries + total from the `{table}_audit` table with bound parameters (Doctrine DBAL) |
| `AuditEntryMapper` | maps raw rows to the DTO, detects ID fields, applies resolved names (pure, unit-tested) |
| `AuditRelatedNameResolver` | resolves related record IDs to names through legacy beans |

All of them are created with `CustomLoader::getObject()`, so a deployment can override any of them with a `MintHCM\Custom\Lib\Audit\…` subclass. Tests: `api/tests/unit/Lib/Audit/`.
