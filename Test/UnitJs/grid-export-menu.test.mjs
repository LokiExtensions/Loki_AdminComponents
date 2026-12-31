import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const partial = readFileSync(new URL(
    '../../view/adminhtml/templates/script/component-partial/mass-actions-component-partial.phtml',
    import.meta.url
), 'utf8');
const exportTemplate = readFileSync(new URL(
    '../../view/adminhtml/templates/grid/export.phtml',
    import.meta.url
), 'utf8');
const script = partial.match(/<script>([\s\S]+)<\/script>/)[1];

function menu({open = true} = {}) {
    const focused = [];
    const methods = runInNewContext(`${script}\nLokiAdminMassActionsComponentPartial`, {});
    const component = {
        ...methods,
        showExportOptions: open,
        $refs: {exportToggle: {focus: () => focused.push('toggle')}},
    };
    return {component, focused};
}

test('Escape closes an open export menu and returns focus to its toggle', () => {
    const {component, focused} = menu();
    component.closeExportOptionsOnEscape();
    assert.equal(component.showExportOptions, false);
    assert.deepEqual(focused, ['toggle']);
});

test('Escape does not take focus when the export menu is closed', () => {
    const {component, focused} = menu({open: false});
    component.closeExportOptionsOnEscape();
    assert.equal(component.showExportOptions, false);
    assert.deepEqual(focused, []);
});

test('clicking outside closes the export menu without moving focus', () => {
    const {component, focused} = menu();
    component.closeExportOptions();
    assert.equal(component.showExportOptions, false);
    assert.deepEqual(focused, []);
});

test('the export toggle exposes its popup and expanded state', () => {
    const toggle = exportTemplate.match(/<button[\s\S]*?data-role="export-toggle">/)[0];
    assert.match(toggle, /:aria-expanded="showExportOptions"/);
    assert.match(toggle, /aria-haspopup="true"/);
    assert.match(toggle, /x-ref="exportToggle"/);
});

test('the export dropdown closes on Escape and outside clicks', () => {
    assert.match(exportTemplate, /@keydown\.escape="closeExportOptionsOnEscape"/);
    assert.match(exportTemplate, /@click\.outside="closeExportOptions"/);
});

test('export options are activated like buttons by the keyboard', () => {
    const item = exportTemplate.match(/<a href="#"[\s\S]*?<\/a>/)[0];
    assert.match(item, /role="button"/);
    assert.match(item, /@keydown\.space\.prevent="exportGrid"/);
});
