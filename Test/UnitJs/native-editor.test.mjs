import assert from 'node:assert/strict';
import {readFileSync, existsSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const path = new URL('../../view/adminhtml/web/js/form/native-editor.js', import.meta.url);

function harness(value) {
    let adapter;
    const nodes = [];
    const instances = new Map();
    const subscriptions = [];
    const ko = {
        applyBindings: () => {},
        cleanNode: () => {}
    };
    const registry = {
        get: (name, callback) => callback ? callback(instances.get(name)) : instances.get(name),
        remove: name => instances.delete(name)
    };
    function layout(configs) {
        nodes.push(...configs);
        for (const config of configs) {
            let current = config.value;
            const observable = next => {
                if (next !== undefined) {
                    current = next;
                    subscriptions.forEach(fn => fn(next));
                }
                return current;
            };
            observable.subscribe = fn => {
                subscriptions.push(fn);
                return {dispose() { subscriptions.splice(subscriptions.indexOf(fn), 1); }};
            };
            instances.set(config.name, {
                value: observable,
                validate: () => ({valid: true}),
                get: () => [],
                destroy() { instances.delete(config.name); }
            });
        }
    }
    if (existsSync(path)) {
        vm.runInNewContext(readFileSync(path, 'utf8'), {
            define: (deps, factory) => { adapter = factory(layout, registry, ko); },
            Promise
        });
    }
    assert.equal(typeof adapter, 'function', 'native editor bridge exists');
    let stored = value;
    return {
        nodes, instances,
        mount: () => adapter({
            name: 'editor_one', config: {component: 'native/editor', wysiwygId: 'native_one'},
            element: {}, value, onChange: next => { stored = next; }
        }),
        stored: () => stored
    };
}

test('native provider receives exact saved directives and Page Builder markup', async () => {
    const value = '<div data-content-type="row">{{widget type="Example"}}{{media url="a.jpg"}}</div>';
    const fixture = harness(value);
    await fixture.mount();
    assert.equal(fixture.nodes[0].data.content, value);
    assert.equal(fixture.nodes[1].value, value);
    assert.equal(fixture.stored(), value);
});

test('native observable changes propagate and teardown unregisters owned components', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    fixture.instances.get('editor_one').value('{{var store.frontend_name}}');
    assert.equal(fixture.stored(), '{{var store.frontend_name}}');
    editor.destroy();
    assert.equal(fixture.instances.size, 0);
});

test('save waits for native Page Builder rendering locks', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    let release;
    const lock = new Promise(resolve => { release = resolve; });
    fixture.instances.get('editor_one_provider').get = () => [{stage: {renderingLocks: [lock]}}];
    let completed = false;
    const saving = editor.flush().then(() => { completed = true; });
    await Promise.resolve();
    assert.equal(completed, false);
    release();
    await saving;
    assert.equal(completed, true);
});

test('native validation prevents submitting an invalid editor', async () => {
    const fixture = harness('');
    const editor = await fixture.mount();
    fixture.instances.get('editor_one').validate = () => ({valid: false});
    await assert.rejects(editor.flush(), /validation/);
});

test('stored template syntax is only passed to properties that are never evaluated', async () => {
    const value = '<p>${ window.alert(1) }</p>';
    const fixture = harness(value);
    await fixture.mount();
    const evaluated = Object.keys(fixture.nodes[1]).filter(key => key !== 'value' && fixture.nodes[1][key] === value);
    assert.deepEqual(evaluated, []);
});

test('saving while Page Builder is still initializing does not fail', async () => {
    const fixture = harness('before');
    const editor = await fixture.mount();
    fixture.instances.get('editor_one_provider').get = () => [{}];
    await editor.flush();
});
