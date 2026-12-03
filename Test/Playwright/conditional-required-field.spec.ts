import {expect, test} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {join} from 'node:path';

function renderForm(root: string): string {
    const phpArgs = ['-d', 'opcache.enable_cli=0'];
    if (process.env.PHP_CONTAINER) {
        const fixture = join(root, 'vendor/loki/magento2-admin-components/Test/Playwright/fixtures/conditional-form.php');
        return execFileSync('docker', ['exec', process.env.PHP_CONTAINER, 'php', ...phpArgs, fixture, root], {encoding: 'utf8'});
    }

    return execFileSync(process.env.PHP_BINARY || 'php', [...phpArgs, join(__dirname, 'fixtures/conditional-form.php'), root], {encoding: 'utf8'});
}

test('only a visible required field blocks Save and continue', async ({page}) => {
    const root = process.env.MAGENTO_ROOT;
    if (!root) throw new Error('Set MAGENTO_ROOT to the test Magento installation.');

    await page.setContent(renderForm(root));
    await page.addScriptTag({path: join(root, 'vendor/loki/magento2-base/view/base/web/js/alpine-csp.min.js')});

    const mode = page.getByLabel('Mode', {exact: true});
    const detail = page.getByLabel('Detail');
    const save = page.getByRole('button', {name: 'Save and continue'});
    const submitted = page.locator('output');

    await expect(detail).toBeAttached();
    await expect(detail).toBeHidden();
    await expect(page.getByLabel('Server note')).toBeVisible();
    const privateNote = page.getByLabel('Private note');
    await expect(privateNote).toBeAttached();
    await expect(privateNote).toBeHidden();
    await save.click();
    await expect(submitted).toHaveText('{"mode":"automatic","detail":""}');

    await mode.fill('custom');
    await mode.press('Tab');
    await expect(detail).toBeVisible();
    await save.click();
    await expect(detail).toBeFocused();
    await expect(submitted).toHaveText('{"mode":"automatic","detail":""}');

    await detail.fill('Configured value');
    await save.click();
    await expect(submitted).toHaveText('{"mode":"custom","detail":"Configured value"}');

    await mode.fill('automatic');
    await mode.press('Tab');
    await expect(detail).toBeHidden();

    const filterMode = page.getByLabel('Filter mode');
    const filterTerm = page.getByLabel('Filter term');
    await expect(filterTerm).toBeAttached();
    await expect(filterTerm).toBeHidden();
    await filterMode.fill('custom');
    await filterMode.press('Tab');
    await expect(filterTerm).toBeVisible();
    await filterMode.fill('automatic');
    await filterMode.press('Tab');
    await expect(filterTerm).toBeHidden();
});
