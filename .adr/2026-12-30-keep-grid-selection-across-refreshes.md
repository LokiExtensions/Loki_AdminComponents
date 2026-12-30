# Keep the grid selection across refreshes

- Date: 2026-12-30
- Status: Accepted

## Context
Every AJAX refresh of a grid initializes its Alpine component again, so the selected and excluded rows were lost when moving to another page. Core grids keep the selection across pages.

## Decision
The selection is kept in memory per grid element for the lifetime of the page. Changing filters, search or views still resets it.

## Consequences
- Backward compatibility: overrides of `selected-component-partial.phtml` must adopt `initSelectedIds()` and `setAllSelected()`.
- Behavior: mass actions include selections and exclusions made on several pages.
