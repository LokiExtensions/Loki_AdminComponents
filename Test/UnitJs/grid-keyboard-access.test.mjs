import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const base = new URL('../../view/adminhtml/templates/', import.meta.url);

function read(path) {
    return readFileSync(new URL(path, base), 'utf8');
}

function partial(name, constant) {
    const source = read(`script/component-partial/${name}.phtml`).match(/<script>([\s\S]+)<\/script>/)[1];
    return runInNewContext(`${source}\n${constant}`, {});
}

function focusable() {
    const node = {focused: false};
    node.focus = () => { node.focused = true; };
    return node;
}

test('choosing a page size closes the menu and submits the limit', () => {
    const component = partial('limit-component-partial', 'LokiAdminLimitComponentPartial');
    const submitted = [];
    component.submit = data => submitted.push(data);
    component.showLimitOptions = true;
    component.setLimitFromElement({target: {getAttribute: () => '50'}});

    assert.equal(component.showLimitOptions, false);
    assert.equal(submitted.length, 1);
    assert.equal(submitted[0].limit, '50');
});

test('opening an inline edit moves focus to its field', () => {
    const component = partial('inline-edit-component-partial', 'LokiAdminInlineEditComponentPartial');
    const field = focusable();
    Object.assign(component, {$refs: {inlineEditField: field}, $nextTick: callback => callback()});
    component.toggleInlineEdit();

    assert.equal(component.showInlineEdit, true);
    assert.equal(field.focused, true);
});

test('closing an inline edit returns focus to its edit button', () => {
    const component = partial('inline-edit-component-partial', 'LokiAdminInlineEditComponentPartial');
    const field = focusable();
    const trigger = focusable();
    Object.assign(component, {
        $refs: {inlineEditField: field, inlineEditTrigger: trigger},
        $nextTick: callback => callback(),
        showInlineEdit: true,
    });
    component.cancelInlineEdit();

    assert.equal(component.showInlineEdit, false);
    assert.equal(trigger.focused, true);
    assert.equal(field.focused, false);
});

test('cancelling an inline edit that is not open changes nothing', () => {
    const component = partial('inline-edit-component-partial', 'LokiAdminInlineEditComponentPartial');
    const trigger = focusable();
    Object.assign(component, {$refs: {inlineEditTrigger: trigger}, $nextTick: callback => callback()});
    component.cancelInlineEdit();

    assert.equal(component.showInlineEdit, false);
    assert.equal(trigger.focused, false);
});

for (const template of ['grid/cell/inline_edit.phtml', 'grid/cell/ui_inline_edit.phtml']) {
    test(`${template} offers a keyboard operable edit button and Escape to cancel`, () => {
        const html = read(template);

        assert.match(html, /x-ref="inlineEditTrigger"/);
        assert.match(html, /@click\.prevent="toggleInlineEdit"/);
        assert.match(html, /@keydown\.escape="cancelInlineEdit"/);
        assert.match(html, /<button[\s\S]*?x-ref="inlineEditTrigger"[\s\S]*?type="button"/);
    });
}
