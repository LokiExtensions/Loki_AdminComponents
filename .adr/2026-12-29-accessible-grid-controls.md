# Native and localized grid controls

- Date: 2026-12-29
- Status: Accepted

## Context

Grid selection commands, nested mass actions and sortable headers relied on pointer clicks on non-interactive elements. Selection checkboxes lacked accessible names, and disclosure state and sort direction were only visual. The filter heading and empty-selection warning were not translatable.

## Decision

Use native buttons for commands while retaining the existing Alpine methods and request payloads. Keep table headers and lists semantic rather than introducing ARIA menus. Expose disclosure state through the existing Alpine booleans, announce the sorted column through `aria-sort`, and name selection checkboxes using translated labels.

Translate the filter heading and supply the mass-action selection warning as an escaped data attribute on the existing form. Preserve the English fallback for older template overrides.

Give range endpoints translated field-qualified labels. Return focus to the filter trigger on Cancel and after filter updates, and preserve the initiating sort button after a grid refresh without taking focus from a different control. Keep an atomic polite status region beside the replaced grid, updating its localized result and selection counts after rendering and selection changes.

## Consequences

- No public PHP signatures, dependencies, configuration, schema or request payloads change.
- The grid `table.phtml`, `massactions.phtml`, `filters.phtml`, `columns-selector.phtml`, `view-selector.phtml` and `export.phtml` templates change. Commands move from list items and headers to buttons; their Alpine handlers and associated data attributes move together.
- The mass-action partial toggles the containing list item for submenu visibility and updates the triggering button's expanded state.
- The range-field and records templates, filter partial and grid component type also change. The grid component preserves the base success hook and adds module-local focus handling; the status region survives replacement of the grid contents.
- Theme overrides must incorporate these markup changes to obtain the accessibility improvements and translated selection warning.
- Existing custom JavaScript action callbacks remain supported; this change does not alter their execution policy.
