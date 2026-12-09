import { test, expect } from '@playwright/test';
import { login } from './helpers';

test.describe('Detail Test Case', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
        await page.goto('/test-cases');
        await page.locator('table.data tbody tr a[title="Detail"]').first().click();
        await expect(page).toHaveURL(/\/test-cases\/\d+/);
    });

    test('bisa mengubah hasil dan tanggal uji langsung dari detail', async ({ page }) => {
        await page.selectOption('#quick_result', 'Passed');
        await page.fill('#quick_test_date', '2026-12-09');
        await page.click('#quick_form button[type="submit"]');

        await expect(page.locator('.alert')).toContainText('berhasil diperbarui');
        await expect(page.locator('#quick_result')).toHaveValue('Passed');
    });

    test('menampilkan panel riwayat eksekusi', async ({ page }) => {
        await expect(page.getByText('Riwayat Eksekusi')).toBeVisible();
        await expect(page.getByText('Penugasan Tester')).toBeVisible();
    });

    test('bisa membuka kartu cetak test case', async ({ page }) => {
        const [popup] = await Promise.all([
            page.waitForEvent('popup'),
            page.click('a[href*="/print"]'),
        ]);

        await expect(popup.locator('h1')).toBeVisible();
        await popup.close();
    });
});
