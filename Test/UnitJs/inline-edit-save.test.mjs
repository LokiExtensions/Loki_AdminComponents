import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const readTemplate = path => readFileSync(new URL(`../../view/adminhtml/templates/${path}.phtml`, import.meta.url), 'utf8');
const source = readTemplate('script/component-partial/inline-edit-component-partial').match(/<script>([\s\S]+)<\/script>/)[1];

function response({redirected = false, type = 'application/json', body = '{}'} = {}) {
    return {
        redirected,
        headers: {get: name => name.toLowerCase() === 'content-type' ? type : null},
        json: async () => JSON.parse(body),
    };
}

async function save(fetchResult, dataset = {}) {
    const alerts = [];
    const submitted = [];
    const notices = [];
    const component = runInNewContext(`${source}\nLokiAdminInlineEditComponentPartial`, {
        FormData: class { append() {} },
        window: {FORM_KEY: 'key', alert: message => alerts.push(message)},
        fetch: () => fetchResult instanceof Error ? Promise.reject(fetchResult) : Promise.resolve(fetchResult),
    });
    const container = {getAttribute: () => '{"title":"Old"}', dataset};
    Object.assign(component, {
        inlineEditSaveUrl: '/save',
        showInlineEdit: true,
        $refs: {inlineEditField: {value: 'New'}},
        submit: data => submitted.push(data),
        announceNotice: message => notices.push(message),
    });
    component.saveUiInlineEdit({target: {closest: () => container, getAttribute: () => 'x'}});
    await new Promise(resolve => setTimeout(resolve, 0));
    return {component, alerts, submitted, notices};
}

test('a successful inline edit closes the editor, refreshes the grid and announces the save', async () => {
    const {component, alerts, submitted, notices} = await save(
        response({body: '{"error":false,"messages":[]}'}), {saved: 'Opgeslagen: Groep, record 5'}
    );
    assert.deepEqual(alerts, []);
    assert.deepEqual(notices, ['Opgeslagen: Groep, record 5']);
    assert.equal(component.showInlineEdit, false);
    assert.equal(submitted.length, 1);
});

test('a redirect to an HTML page shows a clean translated message and keeps the editor open', async () => {
    const dataset = {invalidResponse: 'Sessie verlopen, herlaad de pagina'};
    const {component, alerts, submitted, notices} = await save(response({redirected: true, type: 'text/html'}), dataset);
    assert.deepEqual(notices, []);
    assert.deepEqual(alerts, ['Sessie verlopen, herlaad de pagina']);
    assert.equal(component.showInlineEdit, true);
    assert.deepEqual([...component.inlineEditErrors], ['Sessie verlopen, herlaad de pagina']);
    assert.deepEqual(submitted, []);
});

test('an HTML or malformed JSON body never alerts a raw SyntaxError', async () => {
    for (const reply of [
        response({type: 'text/html; charset=UTF-8', body: '<!doctype html>'}),
        response({type: 'application/json', body: '<!doctype html>'}),
        response({type: 'application/json', body: 'null'}),
    ]) {
        const {component, alerts} = await save(reply);
        assert.equal(alerts.length, 1);
        assert.doesNotMatch(alerts[0], /SyntaxError|JSON|Unexpected/);
        assert.equal(component.showInlineEdit, true);
    }
});

test('a network failure shows the translated fallback and keeps the editor open', async () => {
    const {component, alerts} = await save(new TypeError('Failed to fetch'), {saveFailed: 'Opslaan mislukt'});
    assert.deepEqual(alerts, ['Opslaan mislukt']);
    assert.equal(component.showInlineEdit, true);
});

test('a JSON error result still shows the server messages', async () => {
    const {component, alerts} = await save(response({body: '{"error":true,"messages":["Title is required","Other"]}'}));
    assert.deepEqual(alerts, ['Title is required\nOther']);
    assert.equal(component.showInlineEdit, true);
});

test('a JSON error without messages uses the translated unknown error', async () => {
    const {alerts} = await save(response({body: '{"error":true}'}), {unknownError: 'Er ging iets mis'});
    assert.deepEqual(alerts, ['Er ging iets mis']);
});

test('the inline editor passes translated messages and names its field', () => {
    const template = readTemplate('grid/cell/ui_inline_edit');
    for (const attribute of ['data-invalid-response', 'data-save-failed', 'data-unknown-error']) {
        assert.ok(template.includes(`${attribute}="<?= $escaper->escapeHtmlAttr(__(`), attribute);
    }
    assert.equal(template.match(/aria-label="<\?= \$escaper->escapeHtmlAttr\(\$fieldLabel\) \?>"/g).length, 3);
    assert.ok(template.includes("__('%1, record %2', (string)$column->getData('label'), (string)$item->getId())"));
});

test('the editor keeps focus restorable and groups its controls under the field name', () => {
    const template = readTemplate('grid/cell/ui_inline_edit');
    assert.match(template, /x-ref="inlineEditTrigger"\s+data-focus-key="<\?= \$escaper->escapeHtmlAttr\(\$fieldId\) \?>"/);
    assert.match(template, /data-focus-fallback="<\?= \$escaper->escapeHtmlAttr\(\$fieldId\) \?>"/);
    assert.match(template, /role="group" aria-label="<\?= \$escaper->escapeHtmlAttr\(\$fieldLabel\) \?>"/);
    assert.ok(template.includes('data-saved="<?= $escaper->escapeHtmlAttr(__(\'Saved: %1\', $fieldLabel)) ?>"'));
    assert.ok(template.includes('@click.prevent="saveUiInlineEdit"'));
    assert.ok(template.includes('x-data="LokiAdminInlineEditComponent"'));
    assert.ok(template.includes("$fieldId = 'loki-inline-edit-'.$columnName.'-'.$item->getId();"));
});
