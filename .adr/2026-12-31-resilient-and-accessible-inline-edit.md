# Keep range filters intact and make inline editing robust and accessible

- Date: 2026-12-31
- Status: Accepted

## Context

Playwright runs of a module built on the shared grid found three defects: a range filter (`from_to`) turned into the string `"1,1"` as soon as another filter was applied, a range of `0` to `0` was treated as empty, and an inline edit whose form key had expired alerted a raw `SyntaxError`. A review also found that the open inline editor field had no accessible name, that focus was lost after saving, and that a save was not announced.

## Decision

- `FilterState::jsonSerialize()` returns the raw value (arrays stay arrays), so `State::setFilter()` and `removeFilter()` no longer flatten the filters they re-save. `State::getFilters()` restores a flattened `from_to` string from an earlier session (`"1,2"`) as a range.
- `Filter::isEmpty()` only treats `null` and `''` (and `[]`) as empty. A `from_to` value is empty when both ends are `null` or `''`, so `0` counts as set.
- `saveUiInlineEdit` checks for a redirect or a non-JSON response and alerts a translated message (`data-invalid-response`, `data-save-failed`, `data-unknown-error` on the editor element) instead of the raw error. The editor stays open.
- The inline editor field gets an `aria-label` ("<column label>, record <id>") and its controls are wrapped in a `role="group"` with the same name. The Save and Cancel buttons keep their names.
- The edit button has `data-focus-key` and the Save button the same key as `data-focus-fallback`, so the grid restores focus to the edit button after the refresh. A successful save is announced through the new polite live region `<component id>-notice` (`announceNotice()` in the grid component type), which sits next to the existing status region.

## Consequences

- The `filters` entry of the grid JS data now contains raw values (arrays for ranges and lists) instead of comma separated strings. Nothing in the module reads it.
- `Filter::isEmpty('0')` and ranges containing `0` now count as set, so a filter that was silently dropped now applies.
- Theme overrides of `grid/cell/ui_inline_edit.phtml`, `grid/cell/inline_edit.phtml` and `script/component-type/grid-component-type.phtml` must adopt the attributes and `announceNotice()` to gain the behaviour. Without `data-saved` nothing is announced.
- Errors still use `window.alert()`; inline error text with `aria-describedby` is a possible follow-up, as is saving with Enter in the field.
