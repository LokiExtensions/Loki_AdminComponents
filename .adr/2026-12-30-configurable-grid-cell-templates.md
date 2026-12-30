# Let modules register a grid cell template per UI column component

- Date: 2026-12-30
- Status: Accepted

## Context

`ListingDefinitionReader` chooses the cell template of a UI listing column from a fixed set of built-in rules. Columns that render with their own KnockoutJS template, like the product grid column "Salable Quantity", fell back to the default cell, which showed the raw array (`1: Default Stock: 0`) instead of the native rendering.

## Decision

`ListingDefinitionReader` takes a `cellTemplates` constructor argument that maps the end of a column's JS component path to a cell template. A match takes precedence over the built-in rules. Modules register entries through `di.xml`; an empty suffix never matches.

## Consequences

- Modules can render columns of other modules natively without changing `Loki_AdminComponents`.
- Existing listings are unaffected, as the argument defaults to an empty array.
- No database schema change.
