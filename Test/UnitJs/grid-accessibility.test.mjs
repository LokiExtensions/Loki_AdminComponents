import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const readTemplate = name => readFileSync(new URL(
    `../../view/adminhtml/templates/${name}.phtml`, import.meta.url
), 'utf8');
const massActions = readTemplate('script/component-partial/mass-actions-component-partial')
    .match(/<script>([\s\S]+)<\/script>/)[1];

test('empty mass selection announces the translated form message without submitting', () => {
    const messages = [];
    const component = runInNewContext(`${massActions}\nLokiAdminMassActionsComponentPartial`, {
        alert: message => messages.push(message),
    });
    component.$el = {getAttribute: () => '/mass-action'};
    component.$root = {querySelectorAll: () => []};
    component.hasSelection = () => false;
    component.$refs = {massActionForm: {
        dataset: {selectionRequired: 'Selecteer eerst enkele items'},
        submit: () => assert.fail('An empty selection must not submit'),
    }};
    component.massAction({});
    assert.deepEqual(messages, ['Selecteer eerst enkele items']);
});

test('filter disclosure translates its label and exposes expanded state', () => {
    const template = readTemplate('grid/filters');
    assert.match(template, /escapeHtml\(__\('Filters'\)\)/);
    assert.match(template, /<button[^>]*type="button"[^>]*:aria-expanded="showFilters"/);
});

test('mass action form supplies an escaped translated selection message', () => {
    assert.match(readTemplate('grid/massactions'),
        /data-selection-required="<\?= \$escaper->escapeHtmlAttr\(__\('Please select some items first'\)\) \?>"/);
});

test('selection commands and mass actions use native buttons rather than clickable list items', () => {
    for (const name of ['grid/table', 'grid/massactions']) {
        const template = readTemplate(name);
        assert.doesNotMatch(template, /<li[^>]*@click/);
    }
    for (const action of ['selectAll', 'deselectAll', 'selectAllOnPage', 'deselectAllOnPage']) {
        assert.match(readTemplate('grid/table'), new RegExp(`<button[^\\n]*@click.prevent="${action}"`));
    }
});

test('selection checkboxes are named by one translated, non-empty label each', () => {
    const template = readTemplate('grid/table');
    assert.doesNotMatch(template, /<label[^>]*><\/label>/);
    assert.doesNotMatch(template, /<label class="[^"]*<\?= \$escaper->escapeHtml\(\$css\('data-grid-checkbox-cell-inner'/);
    for (const text of ["__('Select all records')", "__('Select record %1', $item->getId())"]) {
        assert.ok(template.includes(`escapeHtml(${text})`), text);
    }
    assert.doesNotMatch(template, /type="checkbox"[^>]*aria-label=/);
});

test('the hidden label text stays visually hidden', () => {
    const styles = readFileSync(new URL('../../view/adminhtml/web/css/source/_module.less', import.meta.url), 'utf8');
    assert.match(styles, /\.loki-visually-hidden\s*\{[^}]*clip: rect\(0, 0, 0, 0\)/);
});

test('selection menu is a disclosure that Escape closes', () => {
    const template = readTemplate('grid/table');
    assert.match(template, /aria-controls="<\?= \$escaper->escapeHtmlAttr\(\$viewModel->getJsComponentId\(\)\) \?>-select-menu"/);
    assert.match(template, /<ul id="<\?= \$escaper->escapeHtmlAttr\(\$viewModel->getJsComponentId\(\)\) \?>-select-menu"/);
    assert.match(template, /action-multicheck-wrap[^\n]*@keydown.escape="closeSelectedMenu"/);
    const script = readTemplate('script/component-partial/selected-component-partial')
        .match(/<script>([\s\S]+)<\/script>/)[1];
    const component = runInNewContext(`${script}\nLokiAdminSelectedComponentPartial`);
    const focused = [];
    component.focusControl = key => focused.push(key);
    component.showSelectedMenu = true;
    component.closeSelectedMenu();
    assert.equal(component.showSelectedMenu, false);
    assert.deepEqual(focused, ['select-toggle']);
    component.closeSelectedMenu();
    assert.deepEqual(focused, ['select-toggle']);
});

test('mass actions menu and sub menus declare the controlled element', () => {
    const template = readTemplate('grid/massactions');
    assert.match(template, /:aria-expanded="showMassActions" aria-controls="<\?= \$escaper->escapeHtmlAttr\(\$menuId\) \?>"/);
    assert.match(template, /<div id="<\?= \$escaper->escapeHtmlAttr\(\$menuId\) \?>"/);
    assert.match(template, /aria-expanded="false" aria-controls="<\?= \$escaper->escapeHtmlAttr\(\$subMenuId\) \?>"/);
    assert.match(template, /<ul id="<\?= \$escaper->escapeHtmlAttr\(\$subMenuId\) \?>"/);
    assert.match(template, /action-select-wrap[^\n]*@keydown.escape="closeMassActions"/);
    assert.doesNotMatch(template, /<(li|span|div)[^>]*@click/);
});

function massActionsMenu(openItem) {
    const component = runInNewContext(`${massActions}\nLokiAdminMassActionsComponentPartial`);
    const active = openItem ? [openItem] : [];
    component.$root = {querySelectorAll: () => active};
    const focused = [];
    component.focusControl = key => focused.push(key);
    component.showMassActions = true;
    return {component, focused};
}

function submenuItem() {
    const attributes = {};
    const classes = new Set(['_active']);
    const trigger = {
        focused: false,
        attributes,
        setAttribute: (name, value) => { attributes[name] = value; },
        focus() { this.focused = true; },
    };
    return {
        trigger,
        classList: {remove: name => classes.delete(name), has: name => classes.has(name)},
        classes,
        querySelector: () => trigger,
    };
}

test('Escape inside an open sub menu closes only the sub menu and focuses its trigger', () => {
    const item = submenuItem();
    const {component, focused} = massActionsMenu(item);
    component.closeMassActions({target: {closest: () => item}});
    assert.equal(component.showMassActions, true);
    assert.equal(item.classes.has('_active'), false);
    assert.equal(item.trigger.attributes['aria-expanded'], 'false');
    assert.equal(item.trigger.focused, true);
    assert.deepEqual(focused, []);
});

test('Escape in the mass actions menu closes it and returns focus to the toggle', () => {
    const item = submenuItem();
    const {component, focused} = massActionsMenu(item);
    component.closeMassActions({target: {closest: () => null}});
    assert.equal(component.showMassActions, false);
    assert.equal(item.classes.has('_active'), false);
    assert.equal(item.trigger.attributes['aria-expanded'], 'false');
    assert.deepEqual(focused, ['mass-toggle']);
});

test('Escape while the mass actions menu is closed does nothing', () => {
    const {component, focused} = massActionsMenu();
    component.showMassActions = false;
    component.closeMassActions({target: {closest: () => null}});
    assert.deepEqual(focused, []);
});

test('closing the mass actions menu through its toggle also collapses sub menus', () => {
    const item = submenuItem();
    const {component} = massActionsMenu(item);
    component.toggleMassActions();
    assert.equal(component.showMassActions, false);
    assert.equal(item.classes.has('_active'), false);
    assert.equal(item.trigger.attributes['aria-expanded'], 'false');
});

test('form headings are omitted when the label is empty and never use a second page-level h1', () => {
    for (const name of ['form', 'form/fieldset']) {
        const template = readTemplate(name);
        assert.doesNotMatch(template, /<h1/);
        assert.match(template, /<\?php if \(trim\(\(string\)\$block->getLabel\(\)\) !== ''\): \?>\s*<h2><\?= \$escaper->escapeHtml\(\$block->getLabel\(\)\) \?><\/h2>\s*<\?php endif; \?>/);
    }
});

test('sortable headers contain a native sort button and announce the current direction', () => {
    const template = readTemplate('grid/table');
    assert.match(template, /<button type="button" @click.prevent="sortColumn"/);
    assert.match(template, /aria-sort=/);
    assert.match(template, /'ascending' : 'descending'/);
    assert.ok(!template.includes('<?php if ($sortable): ?>@click.prevent="sortColumn"'));
});

test('disclosures expose their existing expanded state', () => {
    for (const [name, state] of [
        ['table', 'showSelectedMenu'], ['columns-selector', 'showColumnsSelector'],
        ['view-selector', 'showViewSelector'], ['massactions', 'showMassActions'],
        ['export', 'showExportOptions'],
    ]) {
        assert.ok(readTemplate(`grid/${name}`).includes(`:aria-expanded="${state}"`), name);
    }
});

test('submenu button toggles its parent visibility and its own expanded state', () => {
    let expanded = false;
    const attributes = {};
    const parent = {classList: {toggle: () => (expanded = !expanded)}};
    const component = runInNewContext(`${massActions}\nLokiAdminMassActionsComponentPartial`);
    component.$el = {
        closest: () => parent,
        setAttribute: (name, value) => { attributes[name] = value; },
    };
    component.toggleMassSubActions();
    assert.equal(attributes['aria-expanded'], 'true');
    component.toggleMassSubActions();
    assert.equal(attributes['aria-expanded'], 'false');
});

test('JavaScript row actions and Save View As are native buttons', () => {
    const table = readTemplate('grid/table');
    assert.match(table, /hasJsMethod\(\)\): \?>\s*<button\s+type="button"/);
    assert.match(table, /hasAlpineMethod\(\)\): \?>\s*<button\s+type="button"/);
    assert.match(readTemplate('grid/view-selector'),
        /<button type="button" :aria-expanded="showNewView" data-focus-key="view-toggle" @click.prevent="toggleNewView"/);
});

test('overridden legacy mass action templates retain the selection warning', () => {
    const messages = [];
    const component = runInNewContext(`${massActions}\nLokiAdminMassActionsComponentPartial`, {
        alert: message => messages.push(message),
    });
    component.$el = {getAttribute: () => '/mass-action'};
    component.$root = {querySelectorAll: () => []};
    component.hasSelection = () => false;
    component.$refs = {massActionForm: {dataset: {}}};
    component.massAction({});
    assert.deepEqual(messages, ['Please select some items first']);
});

test('closing filters returns focus to their trigger', () => {
    const script = readTemplate('script/component-partial/filters-component-partial')
        .match(/<script>([\s\S]+)<\/script>/)[1];
    const component = runInNewContext(`${script}\nLokiAdminFiltersComponentPartial`);
    let focused = false;
    component.$nextTick = callback => callback();
    component.$refs = {filtersToggle: {focus: () => { focused = true; }}};
    component.showFilters = true;
    component.toggleFilters();
    assert.equal(component.showFilters, false);
    assert.equal(focused, true);
});

test('range endpoints include the translated field name', () => {
    const template = readTemplate('form/field_type/from_to');
    assert.ok(template.includes("__('From %1', __($field->getLabel()))"));
    assert.ok(template.includes("__('To %1', __($field->getLabel()))"));
});

test('record summary provides a translated result and selection announcement', () => {
    const template = readTemplate('grid/records');
    assert.ok(template.includes("__('%1 records found, %2 selected')"));
    assert.ok(template.includes("__('selected')"));
});

function massActionsWithOpenSubmenu() {
    const item = submenuItem();
    const {component, focused} = massActionsMenu(item);
    component.$el = {getAttribute: name => name === 'data-url' ? '/mass-action' : null};
    component.hasSelection = () => true;
    component.$refs = {massActionForm: {dataset: {}, submit: () => {}}};
    return {component, item, focused};
}

test('running a mass action collapses open sub menus and closes the menu', () => {
    const {component, item, focused} = massActionsWithOpenSubmenu();
    component.massAction({});
    assert.equal(component.showMassActions, false);
    assert.equal(item.classes.has('_active'), false);
    assert.equal(item.trigger.attributes['aria-expanded'], 'false');
    assert.deepEqual(focused, ['mass-toggle']);
});

test('a cancelled or rejected mass action also collapses open sub menus', () => {
    for (const setup of [
        ({component}) => { component.hasSelection = () => false; },
        ({component}) => {
            component.$el = {getAttribute: name => name === 'data-url' ? '/x' : 'Sure?'};
        },
    ]) {
        const context = massActionsWithOpenSubmenu();
        const component = runInNewContext(`${massActions}\nLokiAdminMassActionsComponentPartial`, {
            alert: () => {},
            window: {confirm: () => false},
        });
        Object.assign(component, {
            $root: context.component.$root,
            $el: context.component.$el,
            $refs: context.component.$refs,
            focusControl: () => {},
            hasSelection: () => true,
            showMassActions: true,
        });
        setup({component});
        component.massAction({});
        assert.equal(component.showMassActions, false);
        assert.equal(context.item.classes.has('_active'), false);
    }
});

test('menu toggles have distinct accessible names that contain their visible text', () => {
    assert.ok(readTemplate('grid/table').includes("aria-label=\"<?= $escaper->escapeHtmlAttr(__('Selection options')) ?>\""));
    assert.ok(readTemplate('grid/massactions').includes("aria-label=\"<?= $escaper->escapeHtmlAttr(__('Bulk actions')) ?>\""));
    assert.ok(readTemplate('grid/table').includes("__('Options')"));
    assert.ok(readTemplate('grid/massactions').includes("__('Actions')"));
});
