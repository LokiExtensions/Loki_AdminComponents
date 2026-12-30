# Resolve the native editor adapter after the Page Builder bridge is wired

- Date: 2026-12-30
- Status: Accepted

## Context
`native-editor.js` resolved its adapter right after scheduling the asynchronous load of the Page Builder event modules. A save clicked while the editor was still mounting could therefore flush before the bridge was attached. Page Builder had already created its instance for the field, but the bridge had not tracked it yet. The flush saw an unregistered Page Builder and failed closed with an ambiguity error, so the form reported the content field as invalid although the author had not changed it.

## Decision
For Page Builder fields, the adapter resolves only after the event modules are loaded, the bridge listeners are attached and an already existing Page Builder instance is tracked. A queued flush therefore runs against a fully wired bridge and keeps all clean-baseline and fail-closed checks. When the event modules cannot be loaded, mounting rejects and the partially created components are destroyed, so the save is blocked instead of continuing without tracking.

## Consequences
- Backward compatibility: none; the adapter API is unchanged. Overrides of `native-editor.js` must also delay resolving the adapter until their Page Builder wiring completed.
- Behavior: saving while the editor is still loading no longer fails for unchanged content; genuinely ambiguous edits still block saving.
