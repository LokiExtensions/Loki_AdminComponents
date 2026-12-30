# Track native editor author changes explicitly

- Date: 2026-12-30
- Status: Accepted

## Context

Native Page Builder can normalize master-format HTML while initializing,
switching viewports, or migrating legacy content. Subscribing directly to the
component value or flushing that value on every save can therefore persist
normalization even when the author only changed another field. Page Builder can
also initialize after the editor field has mounted.

Global interaction flags and payload-less interaction events do not identify
the owning editor or prove authorship. TinyMCE can additionally blur before its
debounced dataStore write, so waiting only for existing rendering locks can
miss a quick type-blur-save.

## Decision

Plain editors keep their direct native value subscription, and Page Builder
modules remain optional. For Page Builder,
`view/adminhtml/web/js/form/native-editor.js` requires the expected namespace
and, when already present, instance identity during `pagebuilder:register`.
Stage-specific `readyAfter` handling and existing-tree traversal are combined
with `contentType:createAfter` filtered by `stageId`, so pre-render content is
tracked without relying on a render ordinal.

Known form and structural commit events confirm author changes only after
content-type and stage ownership validation. Editor-scoped DOM input confirms
source and textarea edits after Page Builder exists. Before lazy registration,
flushing synchronizes the unregistered source value and clears its intent. A
capture-phase Page Builder edit trigger temporarily lends the pending value for
construction, then restores the component's original `initialValue` baseline.
A constructor value mismatch blocks the save instead of using stale content.

TinyMCE initialization accepts Magento's direct raw-editor payload, and
target-bearing change events are scoped to the owning content type. Each editor has content and clean data-store baselines plus
pending-write state. Flushing forces only genuinely pending TinyMCE writes with
`saveContentFromWysiwygToDataStore()`, cancels their debounces, requires an
observed scoped dataStore mutation, and only then captures rendering locks.
Natural debounced writes are not forced again. Separate clean and observed
values allow a quick undo to restore the baseline without saving the old edit.
Pending intent is consumed only by the same record's next mutation, so
overlapping editors cannot consume each other's approval. Data-store baselines
are captured only when the wrapper supplies its actual field name, including
non-`content` fields such as banner `message`.
Data-store and collection mutations are versioned per content type and
classified after the current listener stack, so core-first and bridge-first
listeners behave consistently. Form commits cover their mutation cascade and
structural commits cover related parents without clearing an earlier
unclassified mutation. Type-specific drop events, including asynchronous
column-line completion, confirm their own mutation sequence. Generic mount
completion events confirm asynchronous child creation, while mounts during
known internal synchronization are excluded. Type-specific mount completion
is confirmed after core listeners, and form cascades include core-driven
parent mutations such as tabs state. Mutation and render classification run
after a microtask-then-timer boundary, and flush yields through the same
boundary after rendering locks before any clear, rebase, or save.

A clean render baseline and byte comparison determine whether synchronization
is necessary. Initialization, ready, and viewport lifecycle events can rebase
that baseline only when an actual scoped render observes the internal sync;
a lifecycle event without a render cannot approve raw byte changes. Baselines
are not reset generically on `SetContent`, because undo and redo also use that
path. Undoing to the exact baseline does not save.

Any other rendered byte difference is ambiguous and blocks saving with an
error. A later known commit does not clear an earlier ambiguity. Destroying an
editor detaches exact shared and DOM handlers, removes namespaced Page Builder
listeners, cancels owned pending debounces, disposes subscriptions, and
prevents post-lock synchronization or validation.

## Consequences

- Backward compatibility: no public PHP API change. Custom or internal changes
  without a recognized scoped commit now block saving instead of being silently
  normalized or discarded.
- Changed method signatures: none.
- Templates and layout: none.
- Configuration, DB schema, DI, events, API: no new module configuration or
  endpoints; the adapter consumes existing Page Builder and admin Wysiwyg
  events.
- Behavior: unrelated saves preserve stored HTML, directives, and Page Builder
  markup byte-for-byte. Recognized author edits use Magento's normal
  serialization after rendering finishes. Ambiguous custom paths fail closed.
  Plain source editors are unchanged, and Page Builder remains optional.

## Upgrade notes

Overrides of `view/adminhtml/web/js/form/native-editor.js` must preserve scoped
ownership checks, clean baselines, deterministic pending-write flushing, and
fail-closed behavior. Custom content types must provide an owned form or
structural commit, or target-bearing editor initialization and change events.
Without such a signal, their ambiguous saves intentionally block rather than
claiming reliable author-change classification.
