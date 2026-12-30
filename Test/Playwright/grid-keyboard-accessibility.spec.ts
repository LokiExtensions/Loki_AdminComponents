import {expect, Page, test} from '@playwright/test';
import {execFileSync} from 'node:child_process';
import {randomUUID} from 'node:crypto';

const namespace = 'loki_keyboard_fixture';

function inContainer(...args: string[]): string {
    const root = process.env.MAGENTO_ROOT || '/tmp/magento';
    const phpContainer = process.env.PHP_CONTAINER;
    return (phpContainer
        ? execFileSync('docker', ['exec', '-w', root, phpContainer, ...args], {encoding: 'utf8'})
        : execFileSync(args[0], args.slice(1), {cwd: root, encoding: 'utf8'})
    ).trimEnd();
}

function rows(action: 'seed' | 'cleanup', marker: string): string {
    return inContainer('bash', 'vendor/loki/magento2-admin-components/Test/Playwright/fixtures/rows.sh', action, marker);
}

function resetBookmarks(): void {
    inContainer('magerun2', '--skip-root-check', '--no-interaction', 'db:query',
        `DELETE FROM ui_bookmark WHERE namespace = '${namespace}'`);
}

async function login(page: Page): Promise<void> {
    const adminPath = process.env.MAGENTO_BACKEND_FRONTNAME || process.env.ADMIN_PATH || 'admin';
    const username = process.env.MAGENTO_ADMIN_USER || process.env.ADMIN_USER || 'admin@loki-checkout.com';
    const password = process.env.MAGENTO_ADMIN_PASSWORD || process.env.ADMIN_PASSWORD || 'P@ssw0rd1234';
    await page.goto(`/${adminPath}/`);
    await page.locator('input[name="login[username]"]').fill(username);
    await page.locator('input[name="login[password]"]').fill(password);
    await page.getByRole('button', {name: /sign in/i}).click();
    await expect(page.getByRole('heading', {name: 'Dashboard', exact: true})).toBeVisible({timeout: 60_000});
}

async function openFixture(page: Page, linkName: string, rewrite?: (path: string) => string): Promise<void> {
    const link = page.getByRole('link', {name: linkName, includeHidden: true});
    const url = new URL((await link.first().getAttribute('href'))!, page.url());
    if (rewrite) {
        url.pathname = rewrite(url.pathname);
    }
    await page.goto(url.href);
}

async function gridIdle(page: Page): Promise<void> {
    await page.waitForFunction(() => {
        const grid = document.querySelector('.loki-grid') as (Element & {
            _x_dataStack?: Array<{loading?: boolean}>;
        }) | null;
        return !!grid && Array.isArray(grid._x_dataStack) && grid._x_dataStack.length > 0
            && grid._x_dataStack[0].loading !== true;
    });
}

async function refreshedBy(page: Page, action: () => Promise<unknown>): Promise<void> {
    await gridIdle(page);
    const response = page.waitForResponse(
        response => response.url().includes('/loki_components/index/html/') && response.request().method() === 'POST'
    );
    await action();
    expect((await response).status()).toBe(200);
    await gridIdle(page);
}

test.describe('Keyboard-only grid', () => {
    test.beforeEach(async ({page}) => {
        resetBookmarks();
        await login(page);
        await openFixture(page, 'Keyboard Grid Fixture');
        await expect(page.locator('.loki-grid table.data-grid')).toBeVisible();
        await gridIdle(page);
    });

    test.afterAll(() => resetBookmarks());

    test('sort buttons are reachable by Tab, sort with Enter and Space and keep focus', async ({page}) => {
        const grid = page.locator('.loki-grid');
        const idSort = grid.locator('thead button[data-column="page_id"]');
        const titleSort = grid.locator('thead button[data-column="title"]');
        const titleHeader = grid.locator('thead th[data-column="title"]');

        await grid.locator('input[data-role="select-all"]').focus();
        await page.keyboard.press('Tab');
        await expect(grid.locator('[data-focus-key="select-toggle"]')).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(idSort).toBeFocused();
        await page.keyboard.press('Tab');
        await expect(titleSort).toBeFocused();
        await expect(page.getByRole('button', {name: 'Title', exact: true})).toBeVisible();

        await refreshedBy(page, () => page.keyboard.press('Enter'));
        await expect(titleHeader).toHaveAttribute('aria-sort', 'ascending');
        await expect(titleSort).toBeFocused();

        await refreshedBy(page, () => page.keyboard.press('Space'));
        await expect(titleHeader).toHaveAttribute('aria-sort', 'descending');
        await expect(titleSort).toBeFocused();
        await expect(grid.locator('thead th[aria-sort]')).toHaveCount(1);
    });

    test('selection checkboxes have one translated accessible name each and no empty labels', async ({page}) => {
        const grid = page.locator('.loki-grid');
        const rowCount = await grid.locator('tbody tr.data-row').count();
        expect(rowCount).toBeGreaterThan(1);

        await expect(grid.getByRole('checkbox', {name: 'Select all records', exact: true})).toHaveCount(1);
        await expect(grid.getByRole('checkbox', {name: /^Select record \d+$/})).toHaveCount(rowCount);

        const labelProblems = await grid.locator('table').evaluate(table => {
            const problems: string[] = [];
            table.querySelectorAll('label').forEach(label => {
                if ((label.textContent || '').trim() === '') {
                    problems.push('empty label');
                }
                if (label.querySelector('label') || label.closest('label') !== label) {
                    problems.push('nested label');
                }
            });
            table.querySelectorAll('input[type="checkbox"]').forEach(input => {
                if ((input as HTMLInputElement).labels?.length !== 1) {
                    problems.push(`checkbox ${input.id} has ${(input as HTMLInputElement).labels?.length} labels`);
                }
            });
            return problems;
        });
        expect(labelProblems).toEqual([]);

        const first = grid.locator('tbody tr.data-row input[data-action="select-row"]').first();
        await first.focus();
        await page.keyboard.press('Space');
        await expect(first).toBeChecked();
    });

    test('the selection menu is a keyboard-operable disclosure', async ({page}) => {
        const grid = page.locator('.loki-grid');
        const toggle = grid.locator('[data-focus-key="select-toggle"]');
        const menu = grid.locator('#' + (await toggle.getAttribute('aria-controls')));
        const rowBoxes = grid.locator('tbody input[data-action="select-row"]');

        await expect(grid.getByRole('button', {name: 'Selection options'})).toHaveCount(1);
        await expect(grid.getByRole('button', {name: 'Bulk actions'})).toHaveCount(1);
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(menu).toBeHidden();
        await toggle.focus();
        await page.keyboard.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(menu).toBeVisible();

        await page.keyboard.press('Tab');
        await expect(menu.getByRole('button', {name: 'Select All', exact: true})).toBeFocused();
        await page.keyboard.press('Escape');
        await expect(menu).toBeHidden();
        await expect(toggle).toHaveAttribute('aria-expanded', 'false');
        await expect(toggle).toBeFocused();

        await page.keyboard.press('Enter');
        await expect(menu).toBeVisible();
        await menu.getByRole('button', {name: 'Select All on This Page', exact: true}).focus();
        await page.keyboard.press('Enter');
        await expect(menu).toBeHidden();
        await expect(toggle).toBeFocused();
        for (const box of await rowBoxes.all()) {
            await expect(box).toBeChecked();
        }

        await page.keyboard.press('Space');
        await menu.getByRole('button', {name: 'Deselect All on This Page', exact: true}).focus();
        await page.keyboard.press('Space');
        await expect(toggle).toBeFocused();
        for (const box of await rowBoxes.all()) {
            await expect(box).not.toBeChecked();
        }
    });

    test('bulk actions, sub-actions and Delete work from the keyboard', async ({page}) => {
        const grid = page.locator('.loki-grid');
        const toggle = grid.locator('[data-focus-key="mass-toggle"]');
        const menu = grid.locator('#' + (await toggle.getAttribute('aria-controls')));
        await page.route('**/loki_admin_cms_page/fixture/**', route =>
            route.fulfill({status: 200, contentType: 'text/html', body: '<p>handled</p>'}));

        await grid.locator('tbody input[data-action="select-row"]').first().focus();
        await page.keyboard.press('Space');
        const rowId = await grid.locator('tbody tr.data-row').first().getAttribute('data-item-id');

        await toggle.focus();
        await page.keyboard.press('Enter');
        await expect(toggle).toHaveAttribute('aria-expanded', 'true');
        await expect(menu).toBeVisible();
        await page.keyboard.press('Escape');
        await expect(menu).toBeHidden();
        await expect(toggle).toBeFocused();

        await page.keyboard.press('Space');
        const parent = menu.getByRole('button', {name: /^Change status/});
        const subMenu = grid.locator('#' + (await parent.getAttribute('aria-controls')));
        await expect(parent).toHaveAttribute('aria-expanded', 'false');
        await expect(subMenu).toBeHidden();
        await parent.focus();
        await page.keyboard.press('Enter');
        await expect(parent).toHaveAttribute('aria-expanded', 'true');
        await expect(subMenu.getByRole('button', {name: 'Enable', exact: true})).toBeVisible();
        await subMenu.getByRole('button', {name: 'Disable', exact: true}).focus();
        await page.keyboard.press('Escape');
        await expect(parent).toHaveAttribute('aria-expanded', 'false');
        await expect(parent).toBeFocused();
        await expect(menu).toBeVisible();

        const deleteButton = menu.getByRole('button', {name: 'Delete', exact: true});
        await expect(deleteButton).toHaveAttribute('data-confirm', 'Delete the selected pages?');
        await expect(deleteButton).toHaveAttribute('data-url', /massDelete/);
        await deleteButton.focus();
        const dialog = new Promise<string>(resolve => page.once('dialog', async dialog => {
            resolve(dialog.message());
            await dialog.accept();
        }));
        const navigation = page.waitForRequest(request => request.url().includes('/fixture/massDelete'));
        await page.keyboard.press('Enter');
        expect(await dialog).toBe('Delete the selected pages?');
        const request = await navigation;
        expect(request.method()).toBe('POST');
        expect(request.postData()).toContain(`selected%5B%5D=${rowId}`);
    });
});

test.describe('Range filters', () => {
    test.beforeEach(async ({page}) => {
        resetBookmarks();
        await login(page);
        await openFixture(page, 'Keyboard Grid Fixture');
        await expect(page.locator('.loki-grid table.data-grid')).toBeVisible();
        await gridIdle(page);
    });

    test.afterAll(() => resetBookmarks());

    const applyRange = async (page: Page, from: string, to: string) => {
        const grid = page.locator('.loki-grid');
        await grid.locator('[data-action="grid-filter-toggle"]').click();
        await grid.locator('input[data-name="page_id.from"]').fill(from);
        await grid.locator('input[data-name="page_id.from"]').press('Tab');
        await grid.locator('input[data-name="page_id.to"]').fill(to);
        await grid.locator('input[data-name="page_id.to"]').press('Tab');
        await refreshedBy(page, () => grid.locator('[data-action="grid-filter-apply"]').click());
    };

    test('a range from 0 to 0 filters instead of being ignored', async ({page}) => {
        const grid = page.locator('.loki-grid');
        expect(await grid.locator('tbody tr.data-row').count()).toBeGreaterThan(1);
        await applyRange(page, '0', '0');
        await expect(grid.locator('tbody tr.data-row')).toHaveCount(0);
    });

    test('a range stays a range when another filter is added afterwards', async ({page}) => {
        const grid = page.locator('.loki-grid');
        await applyRange(page, '1', '1');
        await expect(grid.locator('tbody tr.data-row')).toHaveCount(1);

        await grid.locator('[data-action="grid-filter-toggle"]').click();
        await grid.locator('select[data-name="is_active"]').selectOption({label: 'Enabled'});
        await refreshedBy(page, () => grid.locator('[data-action="grid-filter-apply"]').click());
        await expect(grid.locator('tbody tr.data-row')).toHaveCount(1);
        await expect(grid.locator('tbody tr.data-row').first()).toHaveAttribute('data-item-id', '1');
    });
});

test('a form without a label renders no empty heading', async ({page}) => {
    const marker = randomUUID();
    const id = rows('seed', marker);
    try {
        await login(page);
        await openFixture(page, 'Newsletter Duplicate Fixture', path => path.replace('/index/form/', `/index/form/id/${id}/`));
        await expect(page.locator('input[name="template_subject"]')).toBeVisible();

        const headings = await page.locator('.loki-form').locator('h1, h2, h3, h4, h5, h6').evaluateAll(
            elements => elements.map(element => (element.textContent || '').trim())
        );
        expect(headings.filter(text => text === '')).toEqual([]);
        await expect(page.locator('.loki-form h1')).toHaveCount(0);
        await expect(page.locator('h1.page-title')).toHaveCount(1);
    } finally {
        rows('cleanup', marker);
    }
});
