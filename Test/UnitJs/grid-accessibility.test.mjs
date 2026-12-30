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

test('selection checkboxes have translated record-specific accessible names', () => {
    const template = readTemplate('grid/table');
    assert.match(template, /aria-label="<\?= \$escaper->escapeHtmlAttr\(__\('Select all records'\)\)/);
    assert.match(template, /aria-label="<\?= \$escaper->escapeHtmlAttr\(__\('Select record %1', \$item->getId\(\)\)\)/);
    assert.doesNotMatch(template, /<label class="[^"]*<\?= \$escaper->escapeHtml\(\$css\('data-grid-checkbox-cell-inner'/);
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
