# Reset grid selection when the matching product set changes

- Date: 2026-12-29
- Status: Accepted

## Context

Native grid selection is cleared when filters or search change. Retaining an old explicit selection can submit products outside the newly displayed matching set to native mass-action controllers. An all-matching selection also needs to reflect exclusions when deciding whether any records remain selected.

## Decision

`grid-component-type.phtml` clears explicit and excluded IDs before submitting filter, search, filter removal, filter clearing, or bookmark switch/delete updates. Filter and search updates also request page one; bookmark updates retain their own paging configuration. Paging, sorting, column changes, and saving a bookmark retain selection.

`selected-component-partial.phtml` derives selection availability from the selected count rather than the all-matching mode flag.

## Consequences

- Administrators must select records again after changing the matching set.
- Mass actions no longer submit when all matching rows are excluded or the matching set is empty.
- Native mass-action endpoints, ACL checks, form keys, and selected/excluded request formats remain unchanged.
- Template overrides of either changed script template must incorporate these changes.
- No PHP signatures, DI configuration, or database schema change.
