# Keep the form open when a provider fails to save or delete

- Date: 2026-12-31
- Status: Accepted

## Context

A `LocalizedException` thrown by a provider handler on save or delete was not turned into a message. Delete and Save & Duplicate also navigated away before the response arrived, so the error was never seen.

## Decision

`SaveAction` and `DeleteAction` catch `LocalizedException` from the provider handler, add its message as an error and throw `FormValidationException`, the same path that item validators use. The form component no longer closes the form right after submitting a delete or Save & Duplicate; it passes `redirect` with the index URL, so the server redirects only on success.

## Consequences

- The message of a `LocalizedException` thrown by a provider handler is shown to the admin user.
- Theme overrides of `script/component-type/form-component-type.phtml` that call `closeAction()` after submitting keep navigating away before errors arrive and should pass `redirect` instead.
- No signature, configuration or schema changes.
