# Meta Box & ACF Integrations

Both integrations are optional, enabled per-plugin via the admin settings page, and surface custom fields as filter controls. A field is available only when its plugin is active and its integration is on: otherwise a saved block renders no control for it and does not filter on it, and it keeps its field list for when the integration returns. Selected values flow through the unified `gbqf_meta[field_name]=value` URL namespace regardless of source — the field's source (Meta Box vs ACF) is determined internally from the block configuration.

## Meta Box

Active only when the Meta Box plugin is present and the integration is enabled.

- **Field discovery:** the editor picker lists the fields of every group in `rwmb_get_registry('meta_box')`, leaving out layout-only types. Rendering looks each field up in `rwmb_get_registry('field')` and falls back to `rwmb_get_field_settings()` when that lookup fails.
- **Control type:** `auto` (detect from `options`), `select`, `radio`, or `text`. A field with `options` defined renders as select/radio; otherwise a text input.
- **Query filtering:** applied via `meta_query` with exact value matching.
- **Multiple values:** a field with several values sent as a URL array (`?gbqf_meta[tone][]=warm&gbqf_meta[tone][]=cool`) filters with one `IN` clause, because Meta Box stores each value of a multi-value field as its own meta row. A post with any of the values shows, and different fields are ANDed. A field stored as one serialized array (a cloneable or group field) is not matched by it. No Meta Box control sends an array today, so this path is reached through the URL.

## ACF

Active only when ACF is present and the integration is enabled.

- **Field discovery:** `acf_get_field_groups()` then `acf_get_fields($group['key'])`.
- **Field identification:** uses the ACF field **name** (e.g. `project_color`), not the field key (`field_abc123`), for stability across import/export.
- **Control type:** `auto`, `select`, `radio`, `checkboxes`, or `text`.

Auto-detection:

| ACF field type | Detected control |
|----------------|------------------|
| `select`, `button_group` | `select` if it has choices, else `text` |
| `checkbox` | `checkboxes` if it has choices, else `text` |
| `radio` | `radio` if it has choices, else `text` |
| `true_false` | `radio` with All/Yes/No |
| `taxonomy`, `post_object`, `relationship`, `user` | `select` |
| `date_picker`, `number`, `text` | `text` |

- **List storage:** ACF stores a checkbox field, and a select with "Select multiple values" on, as a serialized PHP array. Checkbox controls send URL arrays (`?gbqf_meta[colors][]=red&gbqf_meta[colors][]=blue`); the other controls send one value.
- **Query filtering:** via `meta_query`. Each value matches either as the stored value (exact) or as a string entry in a stored list (`LIKE` on its serialized form), so the control does not have to fit the field's storage. The values ticked in one field are ORed (a post with any of them shows, as with taxonomy checkboxes), and different fields are ANDed.

## Edge case

A field name configured in both integrations on one block is one filter: the Meta Box field is used, or the ACF field when the Meta Box integration is unavailable.
