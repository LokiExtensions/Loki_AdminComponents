# Mark admin grid pages as not cacheable

- Date: 2026-12-30
- Status: Accepted

## Context
On a cacheable layout the shared scripts replace every rendered `form_key` input with the value of the storefront form key cookie. The mass action form of a grid renders the session form key, so a mass action on a freshly loaded grid was rejected with an invalid form key.

## Decision
The `loki-admin.grid.table` block in `view/adminhtml/layout/loki_admin_components_grid.xml` has `cacheable="false"`. Admin pages are never stored in the full page cache.

## Consequences
- Layout: pages using the `loki_admin_components_grid` handle are not cacheable. A module replacing this block must keep the attribute.
