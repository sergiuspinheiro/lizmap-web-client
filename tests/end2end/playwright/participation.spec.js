// @ts-check
import { test, expect } from '@playwright/test';
import { getAuthStorageStatePath } from './globals';

const MODULE = '/admin.php/admin/modules/guide?name=';
const MAP = 'testsrepository/permalink';

/**
 * Enable or disable a module of the administration, for one map
 * @param {import('@playwright/test').Page} page - A page of an administrator
 * @param {string} name - The module
 * @param {boolean} enabled - Enable it
 */
async function enableModule(page, name, enabled) {
    await page.goto(MODULE + name);
    await page.locator(`[name=${name}]`).setChecked(enabled);
    await page.locator(`[name=${name}Projects]`).evaluate(
        (input, value) => input.setAttribute('value', value), enabled ? MAP : ''
    );
    await page.locator('[name=_submit]').click();
    await expect(page.locator(`[name=${name}]`)).toBeChecked({ checked: enabled });
}

test.describe('Participation @write', () => {
    test.describe.configure({ mode: 'serial' });
    test.use({ storageState: getAuthStorageStatePath('admin') });

    /** The participation of these tests */
    let id = '';

    test.beforeAll(async ({ browser }) => {
        const page = await browser.newPage({ storageState: getAuthStorageStatePath('admin') });
        await enableModule(page, 'participation', true);
        await page.close();
    });

    test.afterAll(async ({ browser }) => {
        const page = await browser.newPage({ storageState: getAuthStorageStatePath('admin') });
        if (id) {
            await page.goto('/index.php/view/participation/edit?id=' + id);
            await page.locator('details.participation-delete summary').click();
            await page.locator('[name=confirm]').check();
            await page.locator('details.participation-delete button').click();
        }
        await enableModule(page, 'participation', false);
        await page.close();
    });

    test('Create it, with the time the contributions are kept', async ({ page }) => {
        await page.goto('/index.php/view/participation/edit');
        await page.locator('[name=title]').fill('End to end');
        await page.locator('[name=map]').selectOption(MAP);
        await page.locator('[name=categories]').fill('Trees\nTraffic');
        await page.locator('[name=privacy]').fill('Test');
        await page.locator('[name=published]').check();

        // Without the last day, there is nothing to count the months from
        await page.locator('[name=privateRetention]').selectOption('12');
        await page.locator('main form .btn-primary').click();
        await expect(page.locator('main .alert-danger')).toContainText('last day');
        await expect(page.locator('[name=title]')).toHaveValue('End to end');

        await page.locator('[name=closes]').fill('2099-12-31');
        await page.locator('main form .btn-primary').click();
        await expect(page).toHaveURL(/moderate/);
        id = new URL(page.url()).searchParams.get('id') ?? '';
        await expect(page.locator('main .alert-warning')).toContainText('2100-12-31');
    });

    test('Write a contribution, then follow it', async ({ browser }) => {
        // The language is the one of the visitor
        const context = await browser.newContext({ locale: 'en-US', storageState: { cookies: [], origins: [] } });
        const page = await context.newPage();
        await page.goto('/index.php/view/participation/show?id=' + id);
        await expect(page.locator('.alert-privacy')).toContainText('without a deadline');

        // The draft stays after a reload
        await page.locator('#participation-text').fill('More trees');
        await page.locator('#participation-category').selectOption('Trees');
        await expect(page.locator('#participation-count')).toContainText('1990');
        await page.reload();
        await expect(page.locator('#participation-text')).toHaveValue('More trees');
        await expect(page.locator('#participation-category')).toHaveValue('Trees');

        // By coordinates: the test does not depend on the map
        await page.locator('#siteinfo-query').fill('43.61, 3.87');
        await page.locator('#siteinfo-form button[type=submit]').click();
        await expect(page.locator('#participation-place')).toContainText('43.61');
        await page.locator('[name=read]').check();
        await page.locator('#participation-form button[type=submit]').click();
        const address = page.locator('#participation-address');
        await expect(address).toHaveValue(/follow/);

        await page.goto(await address.inputValue());
        await expect(page.locator('main .alert-info')).toBeVisible();
        // The draft was sent
        await page.goto('/index.php/view/participation/show?id=' + id);
        await expect(page.locator('#participation-text')).toHaveValue('');
        await context.close();
    });

    test('Moderate: search, several at once and conflict', async ({ page, request }) => {
        for (const text of ['Less traffic', 'A bus stop', 'A bench']) {
            const response = await request.post('/index.php/lizmap/participation/contribute', {
                form: { id, lon: 3.87, lat: 43.61, category: 'Traffic', text, read: '1' },
            });
            expect(response.status()).toBe(200);
        }
        const url = '/index.php/view/participation/moderate?id=' + id;
        await page.goto(url);
        await expect(page.locator('article')).toHaveCount(4);
        await page.locator('#moderate-search').fill('TREES');
        await page.locator('.participation-filter button').click();
        await expect(page.locator('article')).toHaveCount(1);
        await page.goto(url + '&category=Traffic');
        await expect(page.locator('article')).toHaveCount(3);

        // Somebody else decides in the meantime
        const other = await page.context().newPage();
        await other.goto(url + '&category=Traffic');
        await other.locator('article').nth(0).locator('button[value=rejected]').click();
        await expect(other.locator('article')).toHaveCount(2);

        await page.locator('.participation-all [type=checkbox]').check();
        await page.locator('[value=approved-all]').click();
        await expect(page.locator('article')).toHaveCount(0);
        await page.goto(url + '&status=approved');
        await expect(page.locator('article')).toHaveCount(2);
        await page.goto(url + '&status=rejected');
        await expect(page.locator('article')).toHaveCount(1);

        // The same decision sent from an old page
        await other.goto(url + '&status=rejected');
        await page.locator('article button[value=approved]').click();
        await expect(page.locator('article')).toHaveCount(0);
        await other.locator('article button[value=rejected]').click();
        await expect(other.locator('body')).toContainText('somebody else decided');
    });
});

test.describe('Check a location plan @write', () => {
    test.use({ storageState: getAuthStorageStatePath('admin') });

    test('A file and a number which are not in the register', async ({ page }) => {
        await enableModule(page, 'locationPlan', true);
        await page.goto('/index.php/view/locationplan/verify');
        await page.locator('main button[type=submit]').click();
        await expect(page.locator('main .alert-danger')).toBeVisible();
        await page.locator('#plan-number').fill('1999/00001');
        await page.locator('main button[type=submit]').click();
        await expect(page.locator('main .alert-danger')).toContainText('1999/00001');
        await page.locator('#plan-file').setInputFiles({ name: 'a.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF') });
        await page.locator('main button[type=submit]').click();
        await expect(page.locator('main .alert-danger')).toContainText('not in the register');
        await enableModule(page, 'locationPlan', false);
    });
});
