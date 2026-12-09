import { test, expect } from '@playwright/test';
import { login } from './helpers';

test.describe('Daftar Test Case', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
        await page.goto('/test-cases');
    });

    test('menampilkan daftar test case terurut berdasarkan nomor', async ({ page }) => {
        await expect(page.locator('table.data tbody tr').first()).toBeVisible();

        const numbers = await page.locator('table.data tbody tr td:nth-child(2)').allTextContents();
        const values = numbers.map((value) => Number(value.trim())).filter((value) => !Number.isNaN(value));

        for (let index = 1; index < values.length; index++) {
            expect(values[index]).toBeGreaterThanOrEqual(values[index - 1]);
        }
    });

    test('select all mencentang seluruh data yang tampil dan mengaktifkan tombol bulk', async ({ page }) => {
        await page.click('#checkAll');

        const checked = await page.locator('.case-checkbox:checked').count();
        const total = await page.locator('.case-checkbox').count();

        expect(checked).toBe(total);
        await expect(page.locator('#bulkSubmit')).toBeEnabled();
        await expect(page.locator('#bulkCount')).not.toHaveText('0');
    });

    test('mencentang satu baris saja hanya mengubah baris tersebut', async ({ page }) => {
        await page.locator('.case-checkbox').first().check();

        await expect(page.locator('#bulkCount')).toHaveText('1');
        await expect(page.locator('#bulkSubmit')).toBeEnabled();
    });

    test('mencari test case berdasarkan teks', async ({ page }) => {
        await page.fill('#q', 'login');
        await page.click('button[type="submit"]');

        await expect(page).toHaveURL(/q=login/);
        await expect(page.locator('table.data tbody tr').first()).toBeVisible();
    });
});
