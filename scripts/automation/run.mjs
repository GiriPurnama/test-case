/**
 * Penjalan ulang langkah uji otomatis.
 *
 *   node scripts/automation/run.mjs --token=<token> --api=<base_url>
 *
 * Mengambil URL awal, langkah rekaman, dan teks yang diharapkan dari aplikasi,
 * menjalankannya dengan Playwright (headless), lalu mengirim hasil + screenshot.
 */
import { chromium } from 'playwright';

const args = Object.fromEntries(
    process.argv.slice(2).map((arg) => {
        const clean = arg.replace(/^--/, '');
        const index = clean.indexOf('=');
        return index === -1 ? [clean, 'true'] : [clean.slice(0, index), clean.slice(index + 1)];
    })
);

const { token, api } = args;

if (!token || !api) {
    console.error('Pemakaian: node run.mjs --token=... --api=...');
    process.exit(1);
}

const base = `${api.replace(/\/$/, '')}/api/automation/recordings/${token}`;

function shortError(error) {
    return String(error && error.message ? error.message : error).split('\n')[0].slice(0, 400);
}

async function sendResult(payload, screenshot) {
    const form = new FormData();
    form.append('status', payload.status);
    form.append('message', payload.message || '');
    form.append('duration_ms', String(payload.duration_ms || 0));
    form.append('steps_total', String(payload.steps_total || 0));
    form.append('log', JSON.stringify(payload.log || []));

    if (screenshot) {
        form.append('screenshot', new Blob([screenshot], { type: 'image/png' }), 'automation.png');
    }

    try {
        const response = await fetch(base + '/result', {
            method: 'POST',
            headers: { Accept: 'application/json' },
            body: form,
        });
        if (!response.ok) {
            console.error('Aplikasi menolak hasil:', response.status, await response.text());
        }
    } catch (error) {
        console.error('Gagal mengirim hasil:', error.message);
    }
}

async function fetchConfig() {
    const response = await fetch(base + '/config', { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        throw new Error(`Konfigurasi rekaman tidak dapat diambil (HTTP ${response.status}).`);
    }
    return response.json();
}

async function runPlayback(config) {
    const steps = Array.isArray(config.steps) ? config.steps : [];
    const startedAt = Date.now();
    const log = [];
    let status = 'passed';
    let message = 'Semua langkah berhasil dijalankan.';
    let screenshot = null;
    let browser;

    try {
        if (!config.start_url) {
            throw new Error('URL awal rekaman kosong.');
        }
        if (steps.length === 0) {
            throw new Error('Rekaman belum berisi langkah.');
        }

        browser = await chromium.launch({ headless: process.env.AUTOMATION_HEADLESS !== 'false' });
        const context = await browser.newContext({ viewport: { width: 1366, height: 850 } });
        const page = await context.newPage();

        await page.goto(config.start_url, { waitUntil: 'domcontentloaded', timeout: 45000 });

        let index = 0;
        for (const step of steps) {
            index++;
            const locator = page.locator(step.selector).first();
            try {
                switch (step.action) {
                    case 'click':
                        await locator.click({ timeout: 10000 });
                        break;
                    case 'fill':
                        await locator.fill(String(step.value ?? ''), { timeout: 10000 });
                        break;
                    case 'select':
                        await locator.selectOption(String(step.value ?? ''), { timeout: 10000 });
                        break;
                    case 'check':
                        await locator.check({ timeout: 10000 });
                        break;
                    case 'uncheck':
                        await locator.uncheck({ timeout: 10000 });
                        break;
                    case 'press':
                        await locator.press(step.key || 'Enter', { timeout: 10000 });
                        break;
                    default:
                        throw new Error(`Aksi tidak dikenal: ${step.action}`);
                }
                await page.waitForLoadState('domcontentloaded', { timeout: 5000 }).catch(() => {});
                await page.waitForTimeout(200);
                log.push({ step: index, action: step.action, selector: step.selector, status: 'ok' });
            } catch (error) {
                const detail = shortError(error);
                log.push({ step: index, action: step.action, selector: step.selector, status: 'failed', message: detail });
                throw new Error(`Langkah ${index} (${step.action} ${step.selector}) gagal: ${detail}`);
            }
        }

        if (config.expected_text) {
            try {
                await page
                    .getByText(config.expected_text, { exact: false })
                    .first()
                    .waitFor({ state: 'visible', timeout: 10000 });
                log.push({ step: 'assert', action: 'expect_text', expected: config.expected_text, status: 'ok' });
            } catch {
                throw new Error(`Teks yang diharapkan tidak ditemukan di halaman: "${config.expected_text}"`);
            }
        }

        screenshot = await page.screenshot({ type: 'png', fullPage: false }).catch(() => null);
    } catch (error) {
        status = 'failed';
        message = shortError(error);
    } finally {
        if (browser) {
            await browser.close().catch(() => {});
        }
    }

    await sendResult(
        {
            status,
            message,
            duration_ms: Date.now() - startedAt,
            steps_total: steps.length,
            log,
        },
        screenshot
    );

    process.exitCode = status === 'passed' ? 0 : 1;
}

try {
    const config = await fetchConfig();
    await runPlayback(config);
} catch (error) {
    console.error(shortError(error));
    process.exitCode = 1;
}
