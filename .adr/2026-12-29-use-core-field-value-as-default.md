# Use the initial value of a core UI form field as its default

- Date: 2026-12-29
- Status: Accepted

## Context

A UI component form field can carry its initial value in `config.value` (for example the website checkboxes of the product form, which hold the website ID or `0`). The core form shows that value until the data provider supplies a value for the field. `FormDefinitionReader` only read `config.default`, so such fields were empty in the Loki form and were posted as unchecked. Saving a product therefore removed its website assignments.

## Decision

`FormDefinitionReader` uses a scalar `config.value` as the field default when `config.default` is absent. An explicit `default` still wins, and any value supplied by the data provider still wins over both.

## Consequences

- Fields that rely on `config.value` render and post the same value as the core form.
- Forms that already define `default` are unaffected.
- No PHP signatures, DI configuration, or database schema change.
