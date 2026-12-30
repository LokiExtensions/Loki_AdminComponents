import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync(new URL('../../view/adminhtml/templates/script/component/editor-component.phtml', import.meta.url), 'utf8')
    .split('<script>')[1].split('</script>')[0];

function editor({required = '0', value = '<p>stored</p>'} = {}) {
    let component;
    let resize;
    let visible = false;
    const mounted = [];
    const context = {
        document: {addEventListener: (name, callback) => callback()},
        Alpine: {data: (name, factory) => { component = factory(); }},
        ResizeObserver: class { constructor(callback) { resize = callback; } observe() {} disconnect() {} },
        MutationObserver: class { observe() {} disconnect() {} },
        setTimeout: () => {},
        require: (dependencies, callback) => callback(() => {
            mounted.push(true);
            return Promise.resolve({flush: () => Promise.resolve('flushed'), destroy() {}});
        })
    };
    vm.runInNewContext(source, context);
    const element = {
        id: 'content',
        dataset: {name: 'content', editorConfig: '{}', required, label: 'Content'},
        getClientRects: () => visible ? [{}] : [],
        querySelector: () => ({querySelectorAll: () => []}),
        querySelectorAll: () => []
    };
    Object.assign(component, {$el: element, $root: element, item: {content: value}});
    component.init();
    return {
        component, mounted,
        show() { visible = true; resize(); },
        flush() {
            const pending = [];
            component.flush({detail: pending});
            return Promise.all(pending);
        }
    };
}

test('a hidden editor is not mounted and leaves its stored content alone', async () => {
    const fixture = editor();
    await fixture.flush();
    assert.equal(fixture.mounted.length, 0);
    assert.equal(fixture.component.item.content, '<p>stored</p>');
});

test('an editor is mounted once when it becomes visible', async () => {
    const fixture = editor();
    fixture.show();
    fixture.show();
    await fixture.flush();
    assert.equal(fixture.mounted.length, 1);
});

test('a required empty editor blocks saving even when it was never opened', async () => {
    const fixture = editor({required: '1', value: ''});
    await assert.rejects(fixture.flush(), /validation/);
});
