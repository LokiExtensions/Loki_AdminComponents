# Restore focus after grid menus and refreshes

- Date: 2026-12-30
- Status: Accepted

## Context

Activating a menu item hides the focused control, and controls without an id lose focus when the grid is replaced. Keyboard and screen reader users then land on the document body.

## Decision

Grid controls name their focus target with `data-focus-key`. A closing menu focuses its toggle. After a refresh the grid focuses the initiating control by id, else by key, else by `data-focus-fallback` for disabled pager buttons. Hidden and disabled candidates are skipped, and focus moved elsewhere by the user is left alone.

## Consequences

Theme overrides of the grid pager, search and menu templates need the same attributes to keep focus. No PHP signatures or request payloads change.
