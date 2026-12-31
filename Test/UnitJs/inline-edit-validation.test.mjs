import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';
import test from 'node:test';

const source = readFileSync(
    new URL('../../view/adminhtml/templates/script/component-partial/inline-edit-component-partial.phtml', import.meta.url),
    'utf8'
).split('<script>')[1].split('</script>')[0];

const MESSAGES = {'required-entry': 'This is a required field.', 'validate-number': 'Please enter a valid number.'};

function createComponent({rules = {}, value = '', response = {error: false}, namespace = 'url_rewrite_listing'} = {}) {
    const fetches = [];
    const context = {
        FormData: class {
            constructor() { this.entries = []; }
            append(name, value) { this.entries.push([name, value]); }
        },
        fetch: (url, options) => {
            fetches.push({url, options});
            return Promise.resolve({
                redirected: false,
                headers: {get: () => 'application/json'},
                json: () => Promise.resolve(response)
            });
        },
        window: {FORM_KEY: 'key', alert() {}},
        String
    };
    const partial = vm.runInNewContext(source + ';LokiAdminInlineEditComponentPartial', context);
    const attributes = {
        'data-row-data': JSON.stringify({request_path: 'old', url_rewrite_id: '5'}),
        'data-validation': JSON.stringify(rules),
        'data-validation-messages': JSON.stringify(MESSAGES),
        'data-namespace': namespace
    };
    const container = {dataset: {}, getAttribute: name => (name in attributes ? attributes[name] : null)};
    const target = {
        closest: () => container,
        getAttribute: name => ({'data-identifier': '5', 'data-property': 'request_path'})[name]
    };
    const field = {value, focused: false, focus() { this.focused = true; }};
    return Object.assign(partial, {
        fetches,
        target,
        field,
        inlineEditSaveUrl: 'inline/save',
        $refs: {inlineEditField: field},
        submit() { this.submitted = true; },
        submitted: false
    });
}

test('an empty value is not posted when the column editor is required-entry', () => {
    const component = createComponent({rules: {'required-entry': true}, value: ''});
    component.saveUiInlineEdit({target: component.target});
    assert.equal(component.fetches.length, 0);
    assert.equal(component.inlineEditError, 'This is a required field.');
    assert.equal(component.hasInlineEditError(), true);
    assert.equal(component.field.focused, true);
});

test('a whitespace-only value is not posted when the column editor is required-entry', () => {
    const component = createComponent({rules: {'required-entry': true}, value: '   '});
    component.saveUiInlineEdit({target: component.target});
    assert.equal(component.fetches.length, 0);
    assert.equal(component.inlineEditError, 'This is a required field.');
});

test('a non-numeric value is not posted when the column editor is validate-number', () => {
    const component = createComponent({rules: {'validate-number': true}, value: 'abc'});
    component.saveUiInlineEdit({target: component.target});
    assert.equal(component.fetches.length, 0);
    assert.equal(component.inlineEditError, 'Please enter a valid number.');
});

test('an empty value is posted when the column editor has no rules', () => {
    const component = createComponent({rules: {}, value: ''});
    component.saveUiInlineEdit({target: component.target});
    assert.equal(component.fetches.length, 1);
    assert.equal(component.inlineEditError, '');
    assert.equal(component.hasInlineEditError(), false);
});

test('a valid value is posted together with the listing namespace', async () => {
    const component = createComponent({rules: {'required-entry': true, 'validate-number': true}, value: '12.5'});
    component.saveUiInlineEdit({target: component.target});
    assert.equal(component.fetches.length, 1);
    const entries = Object.fromEntries(component.fetches[0].options.body.entries);
    assert.equal(entries['items[5][request_path]'], '12.5');
    assert.equal(entries['loki_inline_edit_namespace'], 'url_rewrite_listing');
    await new Promise(done => setImmediate(done));
    assert.equal(component.submitted, true);
});

test('the error is cleared when the editor is typed in or closed', () => {
    const component = createComponent({rules: {'required-entry': true}, value: ''});
    component.saveUiInlineEdit({target: component.target});
    component.clearInlineEditError();
    assert.equal(component.inlineEditError, '');

    component.saveUiInlineEdit({target: component.target});
    component.showInlineEdit = true;
    component.toggleInlineEdit();
    assert.equal(component.inlineEditError, '');
});

test('malformed validation data does not block the save', () => {
    const component = createComponent({rules: {}, value: 'x'});
    component.target.closest = () => ({dataset: {}, getAttribute: name => (name === 'data-row-data' ? '{}' : 'not-json')});
    component.saveUiInlineEdit({target: component.target});
    assert.equal(component.fetches.length, 1);
});
