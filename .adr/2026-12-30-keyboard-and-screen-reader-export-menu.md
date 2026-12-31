# Keyboard and screen reader support for the grid export menu

- Date: 2026-12-30
- Status: Accepted

## Context

The grid export dropdown only changed visually when opened. Its toggle did not expose the popup or its expanded state to assistive technology (WCAG 4.1.2), the menu could only be closed by clicking the toggle again, and the export options were links without a button role that did not react to the Space key.

## Decision

Keep the existing markup and Alpine state. Mark the toggle with `aria-haspopup` and a bound `aria-expanded`, give it an `x-ref` so focus can return to it, and keep the options as anchors with `role="button"` plus a Space key handler, so existing theme styling is unaffected.

Close the menu on Escape while focus is inside the dropdown, returning focus to the toggle only when the menu was open, and close it on a click outside the dropdown without moving focus.

## Consequences

- No PHP, configuration, schema or request payload changes; `exportGrid()` is unchanged.
- The partial gains two methods, `closeExportOptions()` and `closeExportOptionsOnEscape()`; the `export.phtml` template gains attributes. Theme overrides of `export.phtml` must add them to benefit.
- The same toggle attribute is also changed by the broader grid accessibility branch; the resulting conflict on that line is trivial.
