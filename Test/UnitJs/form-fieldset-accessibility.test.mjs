import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import test from 'node:test';
import {runInNewContext} from 'node:vm';

const readTemplate = name => readFileSync(new URL(
    `../../view/adminhtml/templates/${name}.phtml`, import.meta.url
), 'utf8');

test('collapsible fieldset headers toggle with Enter and Space and control their content', () => {
    const template = readTemplate('form');
    assert.ok(template.includes('@keydown.enter.prevent="toggleFieldset"'));
    assert.ok(template.includes('@keydown.space.prevent="toggleFieldset"'));
    const controls = template.match(/aria-controls="<\?= \$escaper->escapeHtmlAttr\((\$\w+)\) \?>"/)[1];
    assert.ok(template.includes(`<div id="<?= $escaper->escapeHtmlAttr(${controls}) ?>"`));
    assert.ok(template.includes(':aria-expanded="isFieldsetOpen"'));
});

test('fieldset toggle keeps aria-expanded in sync with its state', () => {
    const script = readTemplate('script/component-type/form-component-type')
        .match(/<script>([\s\S]+)<\/script>/)[1];
    const context = {};
    for (const name of script.matchAll(/\.\.\.(\w+)/g)) {
        context[name[1]] = {};
    }
    const component = runInNewContext(`${script}\nLokiAdminFormComponentType`, context);
    component.$el = {closest: () => ({getAttribute: () => 'general'})};
    assert.equal(component.isFieldsetOpen(), true);
    component.toggleFieldset();
    assert.equal(component.isFieldsetOpen(), false);
    assert.equal(component.fieldsetClass(), '');
    component.toggleFieldset();
    assert.equal(component.isFieldsetOpen(), true);
    assert.equal(component.fieldsetClass(), '_show');
});
