export const E2E_EMAIL = process.env.E2E_EMAIL || 'admin@testcase.test';
export const E2E_PASSWORD = process.env.E2E_PASSWORD || 'password';

/**
 * Login ke aplikasi dan menunggu dashboard siap.
 */
export async function login(page, email = E2E_EMAIL, password = E2E_PASSWORD) {
    await page.goto('/login');
    await page.fill('#email', email);
    await page.fill('#password', password);
    await page.click('button[type="submit"]');
    await page.waitForURL(/\/dashboard/);
}
