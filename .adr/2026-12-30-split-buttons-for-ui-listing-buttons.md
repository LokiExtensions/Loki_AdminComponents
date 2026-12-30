# Let ui_buttons of a UI listing define the options of a split button

- Date: 2026-12-30
- Status: Accepted

## Context

The buttons that a layout adds to a UI component grid through `ui_buttons` could only link to one URL, so the product grid could not offer "Add Product" for every product type. The template for split buttons had no accessible name for its toggle.

## Decision

A `ui_buttons` item may contain `options`: items with a label, a route and parameters. `UiComponentButtonsResolver` turns them into the sub buttons of the link button, which renders as a split button. Options without a label or route are skipped. The toggle of a split button gets an `aria-label`, `aria-haspopup` and `aria-expanded`.

## Consequences

- Modules can offer several targets behind one primary button.
- Existing buttons are unaffected, as `options` is optional.
- No database schema change.
