import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

function script(path) {
    return readFileSync(new URL('../../view/adminhtml/templates/script/' + path, import.meta.url), 'utf8')
        .split('<script>')[1].split('</script>')[0].replace(/<\?=.*?\?>/g, '');
}

function createForm(flush) {
    let component;
    const context = {
        LokiComponentType: {},
        LokiAdminFieldVisibilityComponentPartial: {},
        CustomEvent: class { constructor(type, options) { this.detail = options.detail; } },
        document: {addEventListener: (name, callback) => callback()},
        Alpine: {data: (name, factory) => { component = factory(); }},
        window: {}
    };
    vm.runInNewContext(
        script('component-type/form-component-type.phtml') + ';' + script('component/ui-form-component.phtml'),
        context
    );
    const editor = {
        closest: () => null,
        getAttribute: () => 'Please correct the field',
        scrollIntoView() {},
        querySelector: () => null,
        focus() {},
        dispatchEvent(event) { event.detail.push(flush()); }
    };
    const calls = [];
    return Object.assign(component, {
        calls,
        item: {content: 'old'},
        openFieldsets: {},
        $root: {querySelectorAll: () => [editor]},
        $el: {getAttribute: name => name === 'data-params' ? '{}' : null},
        $nextTick: callback => callback(),
        validateRequired: () => true,
        post: value => calls.push(['post', value.item.content]),
        submitUrl: 'save',
        uiPostNames: {content: 'content'},
        submitUiForm: (url, fields) => calls.push(['ui', fields[0][1]])
    });
}

function deferred() {
    let resolve;
    const promise = new Promise(done => { resolve = done; });
    return {promise, resolve};
}

for (const [name, run, expected] of [
    ['form', form => form.submit({actions: ['save'], item: form.item}), 'post'],
    ['UI form', form => form.uiSaveAction(), 'ui']
]) {
    test(name + ' save waits for the editor flush before serializing the item', async () => {
        const pending = deferred();
        const form = createForm(() => pending.promise);
        const saving = run(form);
        await Promise.resolve();
        assert.equal(form.calls.length, 0);
        form.item.content = 'new';
        pending.resolve();
        await saving;
        assert.deepEqual(form.calls, [[expected, 'new']]);
    });

    test(name + ' save is blocked with a message when an editor is invalid', async () => {
        const form = createForm(() => Promise.reject(new Error('invalid')));
        await run(form);
        assert.equal(form.calls.length, 0);
        assert.equal(form.uiMessages[0], 'Please correct the field');
    });
}

test('delete does not wait for editors', async () => {
    const form = createForm(() => Promise.reject(new Error('invalid')));
    await form.submit({actions: ['delete'], item: form.item});
    assert.deepEqual(form.calls, [['post', 'old']]);
});
