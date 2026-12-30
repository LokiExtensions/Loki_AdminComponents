# Omit the required rule from optional native editors

- Date: 2026-12-30
- Status: Accepted

## Context

The `editor` field template always wrote `validation.required-entry` into the
native editor configuration, as `false` for fields that are not required.
Magento's UI validator evaluates a rule set to `false` when it is called with
additional parameters, which the UI form element always does. An empty optional
editor therefore failed validation, was reported as invalid by the editor
adapter, and the form could not be saved. The core form saves such content
without complaint.

## Decision

`ViewModel\Form\Field\NativeEditor::getConfig()` now applies the required rule
itself. It sets `validation.required-entry` to `true` for required fields and
removes the key for optional fields, including a rule inherited from the
Magento component definition. Other validation rules are kept. The template
passes `$field->isRequired()` and no longer touches the validation settings.

Keeping the decision in the view model, rather than in the template, makes it
testable without rendering.

## Consequences

- Backward compatibility: none broken. The new third argument is optional and
  defaults to `false`.
- Changed method signatures: `NativeEditor::getConfig(string $name, array $fieldConfig = []): array`
  → `getConfig(string $name, array $fieldConfig = [], bool $required = false): array`
- Templates and layout: `view/adminhtml/templates/form/field_type/editor.phtml`
  (and `pagebuilder.phtml`, which renders it) calls `getConfig()` with the
  required flag. Overrides of `editor.phtml` must do the same, or must not write
  `required-entry: false`.
- Behavior: empty optional editor fields can be saved; empty required editor
  fields are still rejected.

## Upgrade notes

Theme or module overrides of `editor.phtml` that set
`$config['validation']['required-entry']` from `$field->isRequired()` should
pass the flag to `getConfig()` instead, and only set the rule when it is `true`.
