import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const source = readFileSync(new URL(
    '../../view/adminhtml/templates/script/component-type/grid-component-type.phtml',
    import.meta.url
), 'utf8').match(/<script>([\s\S]+)<\/script>/)[1];

function grid(document) {
    const calls = [];
    const context = {document, CSS: {escape: value => value}};
    for (const name of source.matchAll(/\.\.\.(\w+)/g)) {
        context[name[1]] = {};
    }
    context.LokiComponentType = {afterPostSuccess() { calls.push('base'); }};
    const component = runInNewContext(`${source}\nLokiAdminGridComponentType`, context);
    component.$nextTick = callback => callback();
    component.post = () => calls.push('post');
    component.deselectAll = () => {};
    component.elementId = 'grid';
    return {component, calls};
}

test('AJAX sorting restores the initiating button after its replacement', () => {
    let focused = false;
    const oldButton = {id: 'sort-id', isConnected: true};
    const replacement = {focus: () => { focused = true; }};
    const root = {contains: element => element === oldButton || element === replacement};
    const document = {activeElement: oldButton, body: {}, getElementById: id => id === 'grid' ? root : replacement};
    const {component, calls} = grid(document);
    component.$root = root;
    component.submit({sort: {sortBy: 'id'}});
    oldButton.isConnected = false;
    document.activeElement = document.body;
    component.afterPostSuccess();
    assert.equal(focused, true);
    assert.deepEqual(calls, ['post', 'base']);
});

test('AJAX refresh does not steal focus moved outside the grid while loading', () => {
    const oldButton = {id: 'sort-id', isConnected: true};
    const root = {contains: element => element === oldButton};
    const document = {activeElement: oldButton, body: {}, getElementById: () => assert.fail('Must not restore focus')};
    const {component} = grid(document);
    component.$root = root;
    component.submit({});
    oldButton.isConnected = false;
    document.activeElement = {isConnected: true};
    component.afterPostSuccess();
});

test('applying filters falls back to the filter trigger after AJAX hides the panel', () => {
    let focused = false;
    const trigger = {focus: () => { focused = true; }};
    const oldButton = {id: '', isConnected: true};
    const root = {contains: () => true, querySelector: () => trigger};
    const document = {activeElement: oldButton, body: {}, getElementById: () => root};
    const {component} = grid(document);
    component.$root = root;
    component.submit({filters: {}});
    oldButton.isConnected = false;
    document.activeElement = document.body;
    component.afterPostSuccess();
    assert.equal(focused, true);
});

test('translated result announcements update a persistent region outside the replaced grid', () => {
    const status = {textContent: ''};
    const document = {getElementById: id => id === 'grid-status' ? status : null};
    const {component} = grid(document);
    component.$refs = {gridRecords: {dataset: {status: '%1 resultaten, %2 geselecteerd'}}};
    component.totalItems = 12;
    component.getSelectedIdCount = () => 3;
    component.announceGridStatus();
    assert.equal(status.textContent, '12 resultaten, 3 geselecteerd');
    component.totalItems = 4;
    component.getSelectedIdCount = () => 0;
    component.announceGridStatus();
    assert.equal(status.textContent, '4 resultaten, 0 geselecteerd');
});

test('grid initializes one persistent polite atomic status and notice region', () => {
    const regions = {};
    const document = {
        getElementById: id => regions[id],
        createElement: () => {
            const attributes = {};
            return {attributes, setAttribute: (name, value) => { attributes[name] = value; }};
        },
    };
    const {component} = grid(document);
    component.$root = {insertAdjacentElement: (position, element) => {
        assert.equal(position, 'afterend');
        regions[element.id] = element;
    }};
    component.initGridAccessibility();
    component.initGridAccessibility();
    assert.deepEqual(Object.keys(regions).sort(), ['grid-notice', 'grid-status']);
    for (const region of Object.values(regions)) {
        assert.deepEqual(region.attributes, {role: 'status', 'aria-live': 'polite', 'aria-atomic': 'true'});
    }
});

test('a notice is announced in its own live region after clearing it', () => {
    const notice = {textContent: 'old'};
    const document = {getElementById: id => id === 'grid-notice' ? notice : null};
    const {component} = grid(document);
    const callbacks = [];
    component.$nextTick = callback => callbacks.push(callback);
    component.announceNotice('Saved');
    assert.equal(notice.textContent, '');
    callbacks.forEach(callback => callback());
    assert.equal(notice.textContent, 'Saved');
    component.announceNotice('');
    assert.equal(callbacks.length, 1);
});
