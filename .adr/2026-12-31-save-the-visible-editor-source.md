# Save the text of a visible editor source textarea

- Date: 2026-12-31
- Status: Accepted

## Context

Magento Open Source 2.4.8 can load jQuery twice on an admin page, because of a
race in `mage/requirejs/mixins.js`. Core tools such as Insert Variable then
write the source textarea and fire `change` on the other copy of jQuery. The
editor field never hears it, and saving silently stores the old content.

## Decision

Before saving, `flush()` in `view/adminhtml/web/js/form/native-editor.js` takes
the value of a visible source textarea when it differs from the field value,
ignoring line ending differences. It does so for plain editors and for Page
Builder fields whose stage has not been opened.

A hidden textarea is ignored, because the visual editor owns the content then.
Replacing Magento's loader files was rejected as too invasive.

## Consequences

- Backward compatibility: none broken.
- Templates and layout: none.
- Behavior: the text shown in the source textarea is what gets saved. An
  untouched field keeps its stored bytes, including CRLF line endings.

## Upgrade notes

Overrides of `native-editor.js` need the same step to keep inserted text.
