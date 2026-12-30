import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

function script(path) {
    return readFileSync(new URL(
        `../../view/adminhtml/templates/script/${path}.phtml`,
        import.meta.url
    ), 'utf8').match(/<script>([\s\S]+)<\/script>/)[1];
}

function element(overrides = {}) {
    const node = {id: '', disabled: false, focused: false, getAttribute: () => null, ...overrides};
    node.focus = () => { node.focused = true; };
    return node;
}

function grid(active, controls = {}, byId = {}) {
    const source = script('component-type/grid-component-type');
    const root = {
        contains: () => true,
        querySelectorAll: () => [],
        querySelector: selector => controls[selector.match(/data-focus-key="([^"]+)"/)?.[1]] || null,
    };
    const document = {activeElement: active, body: {}, getElementById: id => id === 'grid' ? root : byId[id] || null};
    const context = {document, window: {confirm: () => false}, alert: () => {}};
    for (const name of source.matchAll(/\.\.\.(\w+)/g)) {
        context[name[1]] = {};
    }
    context.LokiComponentType = {afterPostSuccess() {}};
    const component = runInNewContext([
        ...['selected', 'mass-actions', 'columns-selector'].map(
            partial => script(`component-partial/${partial}-component-partial`)
        ),
        source,
        'LokiAdminGridComponentType',
    ].join('\n'), context);
    Object.assign(component, {
        elementId: 'grid',
        $root: root,
        $nextTick: callback => callback(),
        post: () => {},
    });
    component.initSelectedIds();
    return {component, document};
}

function refresh({component, document}) {
    component.submit({});
    document.activeElement = document.body;
    component.afterPostSuccess();
}

const focusKey = key => name => name === 'data-focus-key' ? key : null;

test('paging returns focus to the replaced pager button', () => {
    const next = element();
    const active = element({getAttribute: focusKey('next-page')});
    refresh(grid(active, {'next-page': next}));
    assert.equal(next.focused, true);
});

test('a disabled pager button falls back to the page input', () => {
    const next = element({disabled: true});
    const input = element();
    const active = element({
        getAttribute: name => ({'data-focus-key': 'next-page', 'data-focus-fallback': 'current-page'})[name] || null,
    });
    refresh(grid(active, {'next-page': next, 'current-page': input}));
    assert.equal(next.focused, false);
    assert.equal(input.focused, true);
});

test('a hidden menu item falls back to its menu toggle', () => {
    const hidden = element({getClientRects: () => []});
    const toggle = element();
    const active = element({id: 'col-status', getAttribute: focusKey('columns-toggle')});
    refresh(grid(active, {'columns-toggle': toggle}, {'col-status': hidden}));
    assert.equal(hidden.focused, false);
    assert.equal(toggle.focused, true);
});

for (const [name, open, close, key] of [
    ['select all', 'showSelectedMenu', 'selectAll', 'select-toggle'],
    ['deselect all', 'showSelectedMenu', 'deselectAll', 'select-toggle'],
    ['cancelling columns', 'showColumnsSelector', 'toggleColumnsSelector', 'columns-toggle'],
]) {
    test(`${name} from an open menu focuses its toggle`, () => {
        const toggle = element();
        const {component} = grid(element(), {[key]: toggle});
        component[open] = true;
        component[close]();
        assert.equal(toggle.focused, true);
    });
}

test('a mass action without a selection focuses the actions toggle', () => {
    const toggle = element();
    const {component} = grid(element(), {'mass-toggle': toggle});
    component.$el = {getAttribute: () => '/mass'};
    component.$refs = {massActionForm: {dataset: {}}};
    component.massAction({});
    assert.equal(toggle.focused, true);
});

test('selecting through the header checkbox keeps focus on the checkbox', () => {
    const toggle = element();
    const {component} = grid(element(), {'select-toggle': toggle});
    component.toggleSelectAll();
    assert.equal(toggle.focused, false);
});

for (const [template, keys] of [
    ['table', ['select-toggle']],
    ['massactions', ['mass-toggle']],
    ['columns-selector', ['columns-toggle']],
    ['export', ['export-toggle']],
    ['view-selector', ['view-toggle']],
    ['search', ['search-submit']],
    ['pager/limit', ['limit-toggle']],
    ['pager/pagination', ['previous-page', 'next-page', 'current-page']],
]) {
    test(`grid/${template} declares its focus restore targets`, () => {
        const source = readFileSync(new URL(`../../view/adminhtml/templates/grid/${template}.phtml`, import.meta.url), 'utf8');
        for (const key of keys) {
            assert.match(source, new RegExp(`data-focus-key="${key}"`));
        }
    });
}

test('after an inline save focus returns to the replaced edit button of the same cell', () => {
    const trigger = element();
    const save = element({
        getAttribute: name => ({'data-focus-fallback': 'inline-edit-code-5'})[name] || null,
    });
    refresh(grid(save, {'inline-edit-code-5': trigger}));
    assert.equal(trigger.focused, true);
});
