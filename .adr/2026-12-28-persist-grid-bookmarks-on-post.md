# Keep grid bookmark rendering read-only

- Date: 2026-12-28
- Status: Accepted

## Context
Grid rendering used to persist missing visibility, sort and position settings. The grid already has defaults for rendering, but Magento's sales export can depend on the persisted settings.

## Decision
Calculate missing defaults without writing them during rendering. Complete bookmarks through authorized grid POST operations. When an export needs missing defaults, wait for the grid POST to confirm that the bookmark is complete before submitting the existing export form.

Load saved paging into the transient grid state without saving it again. If a data provider fails, clear the transient search and filters without changing the saved bookmark.

## Consequences
- Opening a grid no longer creates or updates its saved bookmark.
- The export form and grid action script coordinate the first export; overrides of these templates should keep the bookmark readiness check.
- Existing export endpoints and formats are unchanged.
