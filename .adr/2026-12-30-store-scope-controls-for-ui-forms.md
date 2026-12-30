# Offer store scope controls in forms built from UI components

- Date: 2026-12-30
- Status: Accepted

## Context

The core product form edits one store view at a time. Fields with a value per scope show their scope label and a "Use Default Value" checkbox, and the form posts `use_default[<field>]` so that the core controller removes the store view override. The Loki form had neither the checkbox nor a way to select a store view, so store view values could not be edited or restored to the default.

## Decision

- `FormDefinitionReader` reads the `service` template, `scopeLabel` and `disabled` flag of a field. A field with a service offers the default value of its parent scope, and starts out using it when the core form marks it disabled. Such a field is no longer treated as a disabled input.
- `FormDefinition` exposes the `use_default` names and states, and the form component posts `use_default[<name>]` as `1` or `0`.
- `field.phtml` renders the scope label and the checkbox. The input is wrapped in a `fieldset` that is disabled while the default value is used, which covers every field type.
- A form block that sets the `store_switcher` argument renders `StoreSwitcher`, which lists all store views and every store view and links to the current page with another `store` parameter. It is empty in single store mode.

## Consequences

- Core forms that use scope-aware fields keep their existing behaviour in the default scope, because those fields have no service there.
- Posting `use_default` relies on the core controller semantics, so only forms posted to core controllers are affected.
- Template overrides of `field.phtml`, `form.phtml` and `ui-form-component.phtml` must incorporate the changes.
- No database schema change.
