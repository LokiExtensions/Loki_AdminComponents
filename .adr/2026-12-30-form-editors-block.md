# Offer a block for native editors below the fields of a UI component form

- Date: 2026-12-30
- Status: Accepted

## Context

Some parts of a core UI component form are not fields: they are rendered by custom JavaScript or HTML content (like the image gallery of a product). The Loki form posts the remaining data of the data provider as `uiExtraData`, but it offered no place to edit that data.

## Decision

The layout handle `loki_admin_components_form` declares the block `loki-admin.form.editors`, which `form.phtml` renders after the fieldsets. Modules add child blocks to it. A child block lives inside the Alpine scope of the form, so it can read and change `uiExtraData`, which is posted when the form is saved.

## Consequences

- Modules can add native editors for non-field data without changing the form template.
- Forms without editors render the same markup as before.
- No database schema change.
