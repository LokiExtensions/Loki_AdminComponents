# Keyboard-operable grid menus, labelled checkboxes and no empty headings

- Date: 2026-12-30
- Status: Accepted

## Context

A review against WCAG 2.1 AA found remaining gaps after the grid controls were turned into native buttons. The selection menu and the mass-action menu could not be closed with Escape and did not name the element they control. Selection checkboxes were named only by `aria-label` next to an empty, styling-only `<label>`. The form templates rendered an empty `<h1>` when no label was configured, and a second page-level `<h1>` when one was.

## Decision

- The selection menu toggle and the mass-action toggle carry `aria-controls`, pointing at the menu `<ul>` / `<div>` (`<component id>-select-menu`, `<component id>-mass-actions-menu`). Sub-action buttons point at their submenu (`<component id>-mass-actions-menu-sub-<n>`).
- Escape closes the selection menu and returns focus to its toggle. In the mass-action menu, Escape closes the open submenu and focuses its button; Escape outside a submenu closes the menu, collapses all submenus and focuses the toggle (`closeMassActions()` in the mass-actions partial). Closing the menu with its toggle also collapses open submenus.
- Each selection checkbox is named by its own `<label for>` containing translated, escaped text hidden with the new `.loki-visually-hidden` class ("Select all records", "Select record %1"). The `aria-label` attributes and the empty labels are removed, so every checkbox has exactly one label and there is no nested label.
- `form.phtml` and `form/fieldset.phtml` render a heading only when the label is not blank, as `<h2>`: the Magento admin page title already is the page's `<h1>`.
- Running a mass action also collapses open sub menus, and the two menu toggles get the accessible names "Selection options" and "Bulk actions" (they contain the visible "Options" and "Actions"; the `title` of the mass-action toggle stays because other modules' tests locate it).
- Collapsible form fieldset headers (`role="button"`) toggle with Enter and Space and point at their content through `aria-controls`.
- Sorting needs no change: sortable headers already contain a native button that keeps focus after a refresh, and the sorted header carries `aria-sort` (only that one, as in the WAI-ARIA authoring practices).

## Consequences

- Class names and `data-` attributes used by other modules and tests (`data-role="select-all"`, `data-action="select-row"`, `data-row-id`, `data-focus-key`, `th[data-column]`, `[data-role="mass-actions"]`) are unchanged. Selectors on `input[aria-label=...]` for checkboxes must use the label text instead (`getByRole('checkbox', {name})` works unchanged).
- A heading for a labelled form is now an `<h2>`; a form without label no longer renders any heading.
- Theme overrides of `grid/table.phtml`, `grid/massactions.phtml`, `form.phtml` and `form/fieldset.phtml`, and of the mass-actions component partial, must adopt the same attributes and handler to gain the behaviour. The `.loki-visually-hidden` rule ships in the module LESS source.
- Themes that style `h1` inside `.fieldset-wrapper` of forms no longer match the label heading, which is now an `h2`; adjust such selectors.
- The entity-select popup (`form/field_type/entity_select*.phtml`) keeps its own markup. Its `h1.modal-title`, click-only sortable `th`, missing dialog semantics (`aria-modal`, Escape, focus handling) and untranslated row buttons are a known follow-up, out of scope here.
