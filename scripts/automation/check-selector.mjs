/**
 * Cek apakah selector cocok dengan elemen di halaman setelah langkah sebelumnya.
 *
 *   node scripts/automation/check-selector.mjs --token=... --api=... --index=0 --selector="..."
 *
 * Mengeluarkan satu baris JSON: {"count": 1, "visible": 1, "error": null}
 */
import { chromium } from 'playwright';

const args = Object.fromEntries(
    process.argv.slice(2).map((arg) => {
        const clean = arg.replace(/^--/, '');
        const index = clean.indexOf('=');
        return index === -1 ? [clean, 'true'] : [clean.slice(0, index), clean.slice(index + 1)];
    })
);

const { token, api, selector } = args;
const stepIndex = Math.max(0, Number(args.index) || 0);

function print(payload) {
    process.stdout.write(JSON.stringify(payload) + '\n');
}

async function main() {
    if (!token || !api || !selector) {
        print({ count: 0, visible: 0, error: 'Parameter pengecekan tidak lengkap.' });
        return;
    }

    const base = `${String(api).replace(/\/$/, '')}/api/automation/recordings/${token}`;
    let config;
    try {
        const response = await fetch(base + '/config', {
            headers: {
                Accept: 'application/json',
                'X-Automation-Key': process.env.AUTOMATION_RUNNER_KEY || '',
            },
        });
        if (!response.ok) {
            print({ count: 0, visible: 0, error: `Konfigurasi rekaman tidak dapat diambil (HTTP ${response.status}).` });
            return;
        }
        config = await response.json();
    } catch (error) {
        print({ count: 0, visible: 0, error: `Gagal menghubungi aplikasi: ${error.message}` });
        return;
    }

    let browser;
    try {
        browser = await chromium.launch({ headless: true });
        const context = await browser.newContext({ viewport: { width: 1366, height: 850 } });
        const page = await context.newPage();
        await page.goto(config.start_url, { waitUntil: 'domcontentloaded', timeout: 25000 });

        const steps = Array.isArray(config.steps) ? config.steps.slice(0, stepIndex) : [];
        for (const step of steps) {
            try {
                const locator = step.selector ? page.locator(step.selector).first() : null;
                switch (step.action) {
                    case 'wait':
                        await page.waitForTimeout(Math.min(10000, Math.max(0, Number(step.value) || 1000)));
                        break;
                    case 'click':
                        if (locator) await locator.click({ timeout: 5000 });
                        break;
                    case 'fill':
                        if (locator) await locator.fill(String(step.value ?? ''), { timeout: 5000 });
                        break;
                    case 'select':
                        if (locator) await locator.selectOption(String(step.value ?? ''), { timeout: 5000 });
                        break;
                    case 'check':
                        if (locator) await locator.check({ timeout: 5000 });
                        break;
                    case 'uncheck':
                        if (locator) await locator.uncheck({ timeout: 5000 });
                        break;
                    case 'press':
                        if (locator) await locator.press(step.key || 'Enter', { timeout: 5000 });
                        break;
                    default:
                        break;
                }
                await page.waitForLoadState('domcontentloaded', { timeout: 5000 }).catch(() => {});
                await page.waitForTimeout(200);
            } catch {
                // Lewati langkah sebelumnya yang gagal; tetap lanjut cek selector.
            }
        }

        const locator = page.locator(selector);
        const count = await locator.count();
        let visible = 0;
        for (let i = 0; i < count; i++) {
            if (await locator.nth(i).isVisible().catch(() => false)) {
                visible++;
            }
        }

        print({ count, visible, error: null });
    } catch (error) {
        print({ count: 0, visible: 0, error: String(error && error.message ? error.message : error).slice(0, 300) });
    } finally {
        if (browser) {
            await browser.close().catch(() => {});
        }
    }
}

main();
