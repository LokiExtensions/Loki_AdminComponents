# Use the category tree for UI component category fields and fix its class bindings

- Date: 2026-12-30
- Status: Accepted

## Context

The product form of a UI component declares `category_ids` as a select with the JS component `Magento_Catalog/js/components/new-category`. The generic reader turned it into a plain select, and the existing `category_selection` field type could not be used by UI forms: it was not bound to the form item, rendered a second label and wrapper, and its `:class` bindings were wrapped in `$css()`, which turned the Alpine method names into invalid class strings, so the tree menu never opened.

## Decision

- `FormDefinitionReader` takes a `fieldTypesByComponent` argument that maps the end of a field's JS component path to a Loki field type. A match wins over the field type of the form element and skips the select options.
- `FieldTypeAbstract::rendersOwnWrapper()` lets a field type render its own label and wrapper; `field.phtml` then renders only the template. `CategorySelection` uses it.
- The category tree reads its initial selection from the form item through `data-field-code` and writes changes back to it.
- The `:class` bindings of the category tree use the Alpine method names directly.

## Consequences

- Modules can map their own JS components to Loki field types through `di.xml`.
- Existing field types are unaffected, as the new argument defaults to an empty array.
- No database schema change.
