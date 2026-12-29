import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

test('form submission waits for editor flush before serializing the item', async () => {
    const source = readFileSync(new URL('../../view/adminhtml/templates/script/component-type/form-component-type.phtml', import.meta.url), 'utf8');
    const start = source.indexOf('submit(data) {') + 'submit(data) {'.length;
    const end = source.indexOf('\n        },', start);
    let release;
    const pending = new Promise(resolve => { release = resolve; });
    const submitted = [];
    const context = {
        Promise, CustomEvent: class { constructor(type, options) { this.detail = options.detail; } },
        data: {item: {content: 'old'}},
        form: {
            aclResource: 'allowed',
            $root: {querySelectorAll() { return [{dispatchEvent(event) { event.detail.push(pending); }}]; }},
            post: value => submitted.push(value)
        }
    };
    const completion = vm.runInNewContext('(async function () {' + source.slice(start, end) + '}).call(form)', context);
    assert.equal(submitted.length, 0);
    context.data.item.content = 'new';
    release();
    await completion;
    assert.equal(submitted[0].item.content, 'new');
});
