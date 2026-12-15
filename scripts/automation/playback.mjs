/**
 * Logika bersama untuk menjalankan ulang rekaman langkah dengan Playwright.
 * Dipakai oleh run.mjs (satu test case) dan run-batch.mjs (banyak test case).
 */
import { chromium } from 'playwright';

export function shortError(error) {
    return String(error && error.message ? error.message : error).split('\n')[0].slice(0, 400);
}

function recordingBase(api, token) {
    return `${String(api).replace(/\/$/, '')}/api/automation/recordings/${token}`;
}

export async function fetchRecordingConfig(api, token) {
    const response = await fetch(recordingBase(api, token) + '/config', {
        headers: { Accept: 'application/json' },
    });
    if (!response.ok) {
        throw new Error(`Konfigurasi rekaman tidak dapat diambil (HTTP ${response.status}).`);
    }
    return response.json();
}

export async function sendRecordingResult(api, token, payload, screenshot) {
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
        const response = await fetch(recordingBase(api, token) + '/result', {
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

async function checkAssertions(config, page, log) {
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

    if (config.expected_url) {
        const wanted = String(config.expected_url);
        const current = page.url();
        if (!current.includes(wanted)) {
            throw new Error(`URL halaman tidak sesuai. Diharapkan memuat "${wanted}", URL saat ini: ${current}`);
        }
        log.push({ step: 'assert', action: 'expect_url', expected: wanted, status: 'ok' });
    }

    if (config.expected_selector) {
        const selector = String(config.expected_selector);
        try {
            await page.locator(selector).first().waitFor({ state: 'visible', timeout: 10000 });
            log.push({ step: 'assert', action: 'expect_visible', selector, status: 'ok' });
        } catch {
            throw new Error(`Elemen yang diharapkan tidak tampil di halaman: "${selector}"`);
        }
    }

    if (
        config.expected_value_selector &&
        config.expected_value !== null &&
        config.expected_value !== undefined &&
        config.expected_value !== ''
    ) {
        const selector = String(config.expected_value_selector);
        const wanted = String(config.expected_value);
        let actual;
        try {
            actual = await page.locator(selector).first().inputValue({ timeout: 10000 });
        } catch {
            throw new Error(`Kolom input untuk pengecekan nilai tidak ditemukan: "${selector}"`);
        }
        if (actual.trim() !== wanted.trim()) {
            throw new Error(`Nilai input "${selector}" tidak sesuai. Diharapkan "${wanted}", ditemukan "${actual}"`);
        }
        log.push({ step: 'assert', action: 'expect_value', selector, expected: wanted, status: 'ok' });
    }
}

export async function runPlayback(config) {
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
            const locator = step.selector ? page.locator(step.selector).first() : null;
            try {
                switch (step.action) {
                    case 'wait':
                        await page.waitForTimeout(Math.min(60000, Math.max(0, Number(step.value) || 1000)));
                        break;
                    case 'click':
                        if (!locator) {
                            throw new Error('Selector kosong.');
                        }
                        await locator.click({ timeout: 10000 });
                        break;
                    case 'fill':
                        if (!locator) {
                            throw new Error('Selector kosong.');
                        }
                        await locator.fill(String(step.value ?? ''), { timeout: 10000 });
                        break;
                    case 'select':
                        if (!locator) {
                            throw new Error('Selector kosong.');
                        }
                        await locator.selectOption(String(step.value ?? ''), { timeout: 10000 });
                        break;
                    case 'check':
                        if (!locator) {
                            throw new Error('Selector kosong.');
                        }
                        await locator.check({ timeout: 10000 });
                        break;
                    case 'uncheck':
                        if (!locator) {
                            throw new Error('Selector kosong.');
                        }
                        await locator.uncheck({ timeout: 10000 });
                        break;
                    case 'press':
                        if (!locator) {
                            throw new Error('Selector kosong.');
                        }
                        await locator.press(step.key || 'Enter', { timeout: 10000 });
                        break;
                    default:
                        throw new Error(`Aksi tidak dikenal: ${step.action}`);
                }
                await page.waitForLoadState('domcontentloaded', { timeout: 5000 }).catch(() => {});
                await page.waitForTimeout(200);
                log.push({
                    step: index,
                    action: step.action,
                    selector: step.selector ?? null,
                    status: 'ok',
                });
            } catch (error) {
                const detail = shortError(error);
                log.push({
                    step: index,
                    action: step.action,
                    selector: step.selector ?? null,
                    status: 'failed',
                    message: detail,
                });
                throw new Error(`Langkah ${index} (${step.action} ${step.selector ?? '-'}) gagal: ${detail}`);
            }
        }

        await checkAssertions(config, page, log);

        screenshot = await page.screenshot({ type: 'png', fullPage: false }).catch(() => null);
    } catch (error) {
        status = 'failed';
        message = shortError(error);
    } finally {
        if (browser) {
            await browser.close().catch(() => {});
        }
    }

    return {
        status,
        message,
        duration_ms: Date.now() - startedAt,
        steps_total: steps.length,
        log,
        screenshot,
    };
}

export async function executeRecording(api, token) {
    const startedAt = Date.now();
    let config;

    try {
        config = await fetchRecordingConfig(api, token);
    } catch (error) {
        const payload = {
            status: 'failed',
            message: shortError(error),
            duration_ms: Date.now() - startedAt,
            steps_total: 0,
            log: [],
        };
        await sendRecordingResult(api, token, payload, null);
        return payload;
    }

    const payload = await runPlayback(config);
    await sendRecordingResult(api, token, payload, payload.screenshot);

    return payload;
}
