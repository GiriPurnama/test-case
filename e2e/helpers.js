export const E2E_EMAIL = process.env.E2E_EMAIL || 'admin@testcase.test';
export const E2E_PASSWORD = process.env.E2E_PASSWORD || 'password';

/**
 * Login ke aplikasi dan menunggu dashboard siap.
 */
export async function login(page) {
    await page.goto('/login');
    await page.fill('#email', E2E_EMAIL);
    await page.fill('#password', E2E_PASSWORD);
    await page.click('button[type="submit"]');
    await page.waitForURL(/\/dashboard/);
}
