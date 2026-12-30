# Validate the editor rules of inline-edited UI listing columns

- Date: 2026-12-30
- Status: Accepted

## Context

UI component listings declare validation rules per inline editor, such as
`required-entry` on the `request_path` column of `url_rewrite_listing`. The core
grid applies them in the browser only. The Loki grid posted the edited row to
the core `inlineEdit` controller without any check, and that controller does not
validate on the server, so an empty value was saved (`url_rewrite.request_path`
became an empty string).

## Decision

- Browser: the inline editor cell (`grid/cell/ui_inline_edit.phtml`) emits the
  supported rules, their translated messages and the listing namespace as data
  attributes. `saveUiInlineEdit()` applies them before posting, does not post
  when invalid, focuses the field and shows the message in a `role="alert"`
  element that the field references through `aria-describedby` and
  `aria-invalid`. No inline Alpine expressions are used.
- Rules: `Loki\AdminComponents\UiComponent\EditorValidator` supports
  `required-entry` and `validate-number`, the rules that Magento core listings
  declare and that can be mirrored exactly. Other rules are ignored.
- Server: the adminhtml `FrontController` plugin `GuardInlineEditPlugin`
  rejects a POST that carries `loki_inline_edit_namespace` and `items` when an
  item violates the rules of the listing's column editors, answering with the
  same JSON shape as the core controller (`error`, `messages`) and not
  dispatching. `InlineEditAction` (generic grids) applies the rules of a
  column's `editor` data too.

## Consequences

- Backward compatibility: no public API change; `InlineEditAction` gets an
  optional trailing constructor argument.
- The server-side guard is opt-in through the namespace field that the Loki grid
  sends. A request that omits the field goes straight to the core controller,
  which stays unvalidated, exactly as for the core grid.
- The guard validates every posted column that has rules, like the core editor,
  so a row whose other required column is already empty cannot be saved until
  that column is fixed.
- The guard only runs for logged-in admin sessions; ACL checks stay with the
  core controller.
