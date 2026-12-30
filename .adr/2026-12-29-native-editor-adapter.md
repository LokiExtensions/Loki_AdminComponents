# Use the native Magento authoring component

- Date: 2026-12-29
- Status: Accepted

## Context

The shared `editor` field initialized TinyMCE directly, bypassing Magento's
WYSIWYG configuration and insertion tools. The separate `pagebuilder` templates
did not provide a working authoring integration.

## Decision

`ViewModel/Form/Field/NativeEditor::getConfig()` creates the merged native
`wysiwyg` UI definition. Magento selects its editor and Page Builder configuration.
The shared field mounts that component through `uiLayout`, with a dedicated form
provider and a Knockout-owned rendering boundary isolated from Alpine.

`view/adminhtml/web/js/form/native-editor.js` transfers the saved value unchanged,
subscribes to native value changes, and disposes its components when the field is
removed. Form submission waits for native Page Builder rendering locks before
sending the item. Magento retains ownership of gallery, widget and variable
dialogs, their URLs, authorization, and directive formatting.

## Consequences

- Both `editor` and `pagebuilder` field templates use the same adapter.
- `loki_admin_components_form.xml` includes Magento's `editor` layout handle,
  supplying native authoring dialogs and Page Builder setup when installed.
- Existing HTML, directives and Page Builder master-format content are not
  transformed by the bridge. Changes made in the editor use Magento's normal
  serialization.
- Alpine bindings remain named methods; the native Knockout subtree is excluded
  from Alpine processing. No additional CSP permissions are introduced.
- The legacy `Editor` ViewModel remains available, but its custom TinyMCE toolbar
  options no longer configure the shared field. Configure Magento's native
  WYSIWYG providers instead.
- No database schema or persistence API changes.
- CMS, Widget and Variable are explicit dependencies. Disabling any of them
  selects a native textarea fallback. Page Builder remains optional.
- `Form/Field/FieldType/Pagebuilder` now extends `Editor`, so the existing field
  HTML policy preserves its content too.

- Every save path waits for the editors before serializing and is blocked with a message when an editor is invalid. Delete does not wait.
- Field level `wysiwyg` and `wysiwygConfigData` settings of UI component forms are passed to the native component, so fields with Page Builder disabled keep a plain editor.
- A plain source textarea is shown when the native editor can not be loaded.
- Removed `Loki\AdminComponents\ViewModel\Form\Field\Editor`, its DI arguments and the `pagebuilder-component.phtml` template.

- An editor is only mounted when it becomes visible, like the core form, so content of fields that were never opened is saved unchanged.

## Upgrade notes

Template overrides of either editor field or its script must adopt the native
adapter. Consumers requiring native authoring must depend on the first release
containing this change, rather than assuming version 1.4.0 supports it. Page
Builder remains optional and follows Magento configuration.
