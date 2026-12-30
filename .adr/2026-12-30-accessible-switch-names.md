# Give form switches an accessible name

- Date: 2026-12-30
- Status: Accepted

## Context

UI component checkboxes, such as the synonym merge option, often have no field label and carry their caption in a `description` setting. The switch template rendered an unlabeled checkbox without an `id`, so the field label could not point to it and assistive technology announced no name.

## Decision

`UiComponentFieldsetsResolver` passes the field `description` on to the form field. `form/field_type/switch.phtml` now gives its checkbox the field's DOM ID and an `aria-label` taken from the description, falling back to the field label. A non-empty description is also shown as visible text after the switch. All values are escaped.

## Consequences

- Screen readers announce the caption of description-only switches, and a field label now points to its switch.
- Switches without a description or label keep an empty accessible name, as before.
- Custom overrides of `switch.phtml` do not gain this behavior until they adopt the same attributes.
