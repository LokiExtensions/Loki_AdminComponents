# Post UI form dates in the locale format

- Date: 2026-12-30
- Status: Accepted

## Context
Core controllers of UI component forms parse dates in the short date format of the admin locale, which is what the native date component posts. The Loki date input posted `yyyy-mm-dd`, so a date like `2030-01-02` was stored as a date in a different century.

## Decision
The form definition keeps the date format of date fields without a time. `FormDefinition::extractValues()` turns values into `yyyy-mm-dd` for the date input, and the UI form posts them in the locale format.

## Consequences
- Backward compatibility: overrides of `ui-form-component.phtml` must include `uiDateFormats` and `formatUiDate`.
- Behavior: scheduled design dates and other date fields are stored as entered. Date fields with a time are unchanged.
