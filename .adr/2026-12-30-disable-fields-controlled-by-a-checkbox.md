# Disable fields that a ui form disables through a checkbox

- Date: 2026-12-30
- Status: Accepted

## Context

Core ui forms disable a field depending on another field with `imports.disabled = "... index = <field>:checked"`, for example the price of a bundle product with a dynamic price. The generic form rendered such a field as enabled and required, so the form could not be saved.

## Decision

`FormDefinitionReader` records the controlling field as `disabled_by`, `UiComponentFieldsetsResolver` passes it on, and `form/field.phtml` wraps the control in a `<fieldset :disabled>` that follows the value of that field. A disabled control is skipped by the browser validation.

## Consequences

- Fields without such an import are unchanged.
- Only the `:checked` import form is recognized; other imports are ignored as before.
- No database schema change.
