# Recognize keystroke events of inline Page Builder editors as author intent

- Date: 2026-12-30
- Status: Accepted

## Context
`native-editor.js` classifies every Page Builder data-store mutation as an author change or as internal synchronization. An author change is announced by a Magento `tinymceChange` event that carries the editor of the content type. While typing, Magento fires `tinymceChange` for each keystroke with the native `keyup` event as payload. Its `target` is the editable element of the inline editor, not the TinyMCE editor object. The element has the same id as the editor, so the handler found the registered editor record, then ignored the event because the object identity did not match.

The debounced data-store write that follows typing was therefore not backed by any author intent. Whether it was tolerated depended on a race: it passed only while the bridge still treated the stage as synchronizing internally, and failed with the unclassified-change error once the stage render had completed first. Authors saw `Please correct the field "Content" before saving.` for text they had typed on the stage.

## Decision
The intent handler accepts an event target that is the editor itself, or the element the editor owns (`getBody()` or `getElement()` of the registered editor). It then records the intent on the registered editor, exactly as for an editor-object target. Elements that are not owned by the registered editor are still ignored, so one editor cannot approve the changes of another, and unclassified changes still block saving.

## Consequences
- Backward compatibility: none; no public API, template or configuration changes.
- Behavior: typing on the Page Builder stage and saving is no longer rejected depending on render timing. Unrelated or unrecognized data changes still fail closed.
- Overrides of `view/adminhtml/web/js/form/native-editor.js` must resolve intent targets by editor ownership rather than by object identity.
