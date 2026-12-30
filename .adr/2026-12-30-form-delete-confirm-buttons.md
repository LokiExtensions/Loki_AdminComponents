# Follow core behaviour for `deleteConfirm` form buttons

- Date: 2026-12-30
- Status: Accepted

## Context
Buttons of a UI component form that call `deleteConfirm()` were always turned into a POST. Core only posts when post data is passed; without it, it navigates to the URL, and some of those controllers accept GET requests only. JavaScript-escaped confirmation messages were also shown with their escape sequences mangled.

## Decision
`Loki\AdminComponents\Ui\Button\ButtonsResolver\UiFormButtonsResolver` posts only when `deleteConfirm()` receives post data. Otherwise it creates a link button, and `redirectAction()` in `view/adminhtml/templates/script/component-type/form-component-type.phtml` asks for confirmation when the button has a `confirm` attribute. Confirmation messages are JavaScript-unescaped before HTML entities are decoded.

## Consequences
- Backward compatibility: buttons using `deleteConfirm()` without post data now send a GET request, like the core form. A module that relied on a POST must pass post data.
- Templates and layout: overrides of `form-component-type.phtml` need the confirmation check in `redirectAction()`.
