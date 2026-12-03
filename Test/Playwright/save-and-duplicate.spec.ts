import {expect, test} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {randomUUID} from 'node:crypto';

function fixture(action: 'seed' | 'query' | 'cleanup', marker: string): string {
    const root = process.env.MAGENTO_ROOT || '/tmp/magento';
    const args = ['vendor/loki/magento2-admin-components/Test/Playwright/fixtures/rows.sh', action, marker];
    const phpContainer = process.env.PHP_CONTAINER;
    return (phpContainer
        ? execFileSync('docker', ['exec', '-w', root, phpContainer, 'bash', ...args], {encoding: 'utf8'})
        : execFileSync('bash', args, {cwd: root, encoding: 'utf8'})
    ).trimEnd();
}

test('Save & Duplicate rejects whitespace and creates exactly one copy on retry', async ({page}) => {
    const marker = randomUUID();
    const id = fixture('seed', marker);
    try {
        expect(id).toMatch(/^\d+$/);
        const adminPath = process.env.MAGENTO_BACKEND_FRONTNAME || process.env.ADMIN_PATH || 'admin';
        const username = process.env.MAGENTO_ADMIN_USER || process.env.ADMIN_USER || 'admin@loki-checkout.com';
        const password = process.env.MAGENTO_ADMIN_PASSWORD || process.env.ADMIN_PASSWORD || 'P@ssw0rd1234';
        await page.goto(`/${adminPath}/`);
        await page.locator('input[name="login[username]"]').fill(username);
        await page.locator('input[name="login[password]"]').fill(password);
        await page.getByRole('button', {name: /sign in/i}).click();
        await expect(page.getByRole('heading', {name: 'Dashboard', exact: true})).toBeVisible();

        const formLink = page.getByRole('link', {name: 'Newsletter Duplicate Fixture', includeHidden: true});
        const formUrl = new URL((await formLink.getAttribute('href'))!, page.url());
        formUrl.pathname = formUrl.pathname.replace('/index/form/', `/index/form/id/${id}/`);
        await page.goto(formUrl.href);

        const subject = page.locator('input[name="template_subject"]');
        const duplicate = page.getByRole('button', {name: 'Save & Duplicate', exact: true});
        await expect(subject).toHaveValue('Original subject');
        await subject.fill('   ');
        await duplicate.click();
        await expect(page.getByText('"Subject" is a required field.', {exact: true})).toBeVisible();
        await expect(page).toHaveURL(formUrl.href);
        expect(fixture('query', marker)).toBe(`${id}\tOriginal subject`);

        const corrected = 'Corrected subject';
        await subject.fill(corrected);
        await duplicate.click();
        await expect(page).toHaveURL(/\/newsletter\/template\//);
        const rows = fixture('query', marker).split('\n').map(row => row.split('\t'));
        expect(rows).toHaveLength(2);
        expect(rows[0]).toEqual([id, corrected]);
        expect(rows[1]).toEqual([expect.stringMatching(/^\d+$/), corrected]);
        expect(rows[1][0]).not.toBe(id);
    } finally {
        fixture('cleanup', marker);
    }
});
