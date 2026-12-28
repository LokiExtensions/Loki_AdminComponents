import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const template = readFileSync(new URL(
    '../../view/adminhtml/templates/script/component-partial/mass-actions-component-partial.phtml',
    import.meta.url
), 'utf8');
const script = template.match(/<script>([\s\S]+)<\/script>/)[1];

function grid({ready = false, responseReady = true} = {}) {
    const calls = [];
    const form = {
        dataset: {bookmarkReady: ready ? '1' : '0', bookmarkError: 'Export could not be prepared.'},
        isConnected: true,
        submit() {
            calls.push(['export', this.action]);
        },
    };
    const context = {
        fetch: async (url, request) => {
            calls.push(['prepare', url, request.method, request.headers.formKey, JSON.parse(request.body)]);
            return {ok: true, text: async () => '<div></div>'};
        },
        DOMParser: class {
            parseFromString() {
                return {getElementById: () => ({querySelector: () => responseReady ? {} : null})};
            }
        },
        LokiAjaxQueue: {
            getPostUrl: () => '/grid-update',
            getFormKey: () => 'mock-form-key',
            getPostHeaders: formKey => ({formKey}),
            buildRequestBody: requests => JSON.stringify(requests.map(({update}) => update)),
        },
        Alpine: {store: () => ({addErrorMessage: message => calls.push(['error', message])})},
    };
    const methods = runInNewContext(`${script}\nLokiAdminMassActionsComponentPartial`, context);
    return {
        calls,
        component: {
            ...methods,
            aclResource: 'Example_Module::view',
            elementId: 'example-grid',
            $el: {getAttribute: () => '/export'},
            $refs: {exportForm: form},
        },
    };
}

test('first export waits for bookmark defaults to be persisted', async () => {
    const {calls, component} = grid();
    await component.exportGrid();
    assert.deepEqual(calls, [
        ['prepare', '/grid-update', 'POST', 'mock-form-key', [
            {prepareExport: true, aclResource: 'Example_Module::view'},
        ]],
        ['export', '/export'],
    ]);
});

test('export is not submitted when defaults remain incomplete', async () => {
    const {calls, component} = grid({responseReady: false});
    await component.exportGrid();
    assert.deepEqual(calls.map(([action]) => action), ['prepare', 'error']);
});

test('export with complete defaults submits directly', async () => {
    const {calls, component} = grid({ready: true});
    await component.exportGrid();
    assert.deepEqual(calls, [['export', '/export']]);
});
