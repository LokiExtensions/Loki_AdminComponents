# Make inline editing keyboard operable and close the page-size menu

- Date: 2026-12-30
- Status: Accepted

## Context

Inline editing in a grid opened only on double-click, so keyboard users could not edit a cell (WCAG 2.1.1 Keyboard). After choosing a page size, the page-size menu stayed open because its state lives on the grid component, which survives the AJAX refresh of the pager.

## Decision

- Both inline edit cell templates (`inline_edit.phtml`, `ui_inline_edit.phtml`) render an **Edit** button with an accessible name that includes the column. It opens the editor; double-click still works.
- Opening the editor moves focus to its field. **Escape** and the cancel button close it and return focus to the Edit button (`cancelInlineEdit()`).
- `setLimitFromElement()` closes the page-size menu before submitting the new limit.

## Consequences

- Cells with inline editing show an extra button, so themes that override these two templates must adopt the markup.
- Saving still refreshes the grid, so focus after a save follows the existing grid focus restoration.
- No change in the data posted to the server and no database schema change.
