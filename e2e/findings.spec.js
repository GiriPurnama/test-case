import { test, expect } from '@playwright/test';
import { login } from './helpers';

test.describe('Temuan UAT', () => {
    test.beforeEach(async ({ page }) => {
        await login(page);
    });

    test('dapat membuat temuan baru', async ({ page }) => {
        await page.goto('/findings/create');

        const title = 'Temuan E2E ' + Date.now();
        await page.fill('#title', title);
        await page.fill('#description', 'Dibuat oleh pengujian end-to-end.');
        await page.selectOption('#severity', 'tinggi');
        await page.click('button[type="submit"]');

        await expect(page).toHaveURL(/\/findings\/\d+/);
        await expect(page.locator('h2').first()).toContainText(title);
    });

    test('daftar temuan dapat difilter berdasarkan status', async ({ page }) => {
        await page.goto('/findings');
        await page.selectOption('#status', 'terbuka');
        await page.click('button[type="submit"]');

        await expect(page).toHaveURL(/status=terbuka/);
    });
});
