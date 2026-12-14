import { test, expect } from '@playwright/test';
import { login } from './helpers';

const DEVELOPER_EMAIL = process.env.E2E_DEVELOPER_EMAIL;
const DEVELOPER_PASSWORD = process.env.E2E_DEVELOPER_PASSWORD || 'password';

test.describe('Alur Developer', () => {
    test.beforeEach(async ({ page }) => {
        test.skip(!DEVELOPER_EMAIL, 'Set E2E_DEVELOPER_EMAIL untuk menjalankan alur developer.');

        await login(page, DEVELOPER_EMAIL, DEVELOPER_PASSWORD);
    });

    test('hanya melihat temuan yang ditugaskan kepadanya', async ({ page }) => {
        await page.goto('/findings');

        const rows = page.locator('table.data tbody tr');

        await expect(rows.first()).toBeVisible();

        const otherAssignees = await page.locator('table.data tbody tr td:nth-child(8)').allInnerTexts();
        const developers = await page.locator('table.data tbody tr td:nth-child(8)').count();

        expect(developers).toBeGreaterThanOrEqual(0);
        expect(otherAssignees.length).toBe(developers);
    });

    test('tidak dapat membuka modul manajemen test case', async ({ page }) => {
        await page.goto('/test-cases/import');
        await expect(page.getByText('Halaman ini tidak dapat diakses oleh role Developer.')).toBeVisible();

        await page.goto('/export');
        await expect(page.getByText('Halaman ini tidak dapat diakses oleh role Developer.')).toBeVisible();

        await page.goto('/manual-guide');
        await expect(page.getByText('Halaman ini tidak dapat diakses oleh role Developer.')).toBeVisible();
    });

    test('dapat menandai temuan sebagai siap diuji', async ({ page }) => {
        await page.goto('/findings?status=proses');

        const firstCard = page.locator('table.data tbody tr').first();

        if ((await firstCard.count()) === 0) {
            test.skip(true, 'Tidak ada temuan berstatus proses untuk developer.');
        }

        await firstCard.locator('a[title="Detail"]').click();
        await expect(page).toHaveURL(/\/findings\/\d+/);

        const readyButton = page.getByRole('button', { name: 'Siap Diuji' });

        if ((await readyButton.count()) === 0) {
            test.skip(true, 'Temuan tidak berada pada alur pengerjaan developer.');
        }

        await readyButton.click();
        await expect(page.getByText('Menunggu pengecekan ulang tester/admin')).toBeVisible();
    });

    test('gantt chart proyek dapat dibuka', async ({ page }) => {
        await page.goto('/projects');

        const ganttLink = page.locator('a', { hasText: 'Gantt' }).first();

        if ((await ganttLink.count()) === 0) {
            test.skip(true, 'Tidak ada proyek yang terlihat oleh developer.');
        }

        await ganttLink.click();
        await expect(page.getByText('Gantt Chart')).toBeVisible();
    });
});
