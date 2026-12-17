/**
 * Logika bersama untuk menjalankan ulang rekaman langkah dengan Playwright.
 * Dipakai oleh run.mjs (satu test case) dan run-batch.mjs (banyak test case).
 */
import { chromium } from 'playwright';

export function shortError(error) {
    return String(error && error.message ? error.message : error).split('\n')[0].slice(0, 400);
}

/**
 * Bacak opsi baris perintah (--headed / --headless) menjadi nilai headless.
 * Mengembalikan undefined bila tidak ada opsi sehingga mode bawaan/env dipakai.
 */
export function headlessFromArgs(args = {}) {
    const truthy = (value) => ['true', '1', 'yes', 'on'].includes(String(value ?? '').trim().toLowerCase());

    if (args.headed !== undefined) {
        return !truthy(args.headed);
    }

    if (args.headless !== undefined) {
        return truthy(args.headless);
    }

    return undefined;
}

/**
 * Tentukan apakah browser dijalankan tanpa jendela (headless).
 * Urutan: opsi eksplisit > env AUTOMATION_HEADLESS > bawaan (headless).
 */
export function resolveHeadless(options = {}) {
    if (typeof options.headless === 'boolean') {
        return options.headless;
    }

    const env = process.env.AUTOMATION_HEADLESS;
    if (env !== undefined && env !== null && String(env).trim() !== '') {
        return String(env).trim().toLowerCase() !== 'false';
    }

    return true;
}

function recordingBase(api, token) {
    return `${String(api).replace(/\/$/, '')}/api/automation/recordings/${token}`;
}

export async function fetchRecordingConfig(api, token, params = {}) {
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(params || {})) {
        if (value !== undefined && value !== null && value !== '') {
            query.set(key, String(value));
        }
    }
    const suffix = query.toString() ? `?${query.toString()}` : '';
    const response = await fetch(recordingBase(api, token) + '/config' + suffix, {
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
    if (payload.run_id) {
        form.append('run_id', String(payload.run_id));
    }
    if (payload.attempts) {
        form.append('attempts', String(payload.attempts));
    }
    if (payload.accessibility) {
        form.append('accessibility', JSON.stringify(payload.accessibility));
    }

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

    const checks = Array.isArray(config.checks) ? config.checks : [];
    let checkNumber = 0;
    for (const check of checks) {
        checkNumber++;
        const type = String(check.type || 'text');
        const expected = check.expected !== null && check.expected !== undefined ? String(check.expected) : '';
        const selector = check.selector ? String(check.selector) : '';
        const checkId = check.id ? String(check.id) : null;
        try {
            if (type === 'text') {
                await page.getByText(expected, { exact: false }).first().waitFor({ state: 'visible', timeout: 10000 });
            } else if (type === 'url') {
                if (!page.url().includes(expected)) {
                    throw new Error(`URL saat ini ${page.url()} tidak memuat "${expected}"`);
                }
            } else if (type === 'selector') {
                if (!selector) throw new Error('Selector kosong.');
                await page.locator(selector).first().waitFor({ state: 'visible', timeout: 10000 });
            } else if (type === 'value') {
                if (!selector) throw new Error('Selector kosong.');
                const actual = await page.locator(selector).first().inputValue({ timeout: 10000 });
                if (actual.trim() !== expected.trim()) {
                    throw new Error(`Nilai "${selector}" adalah "${actual}", diharapkan "${expected}"`);
                }
            } else {
                throw new Error(`Tipe pengecekan tidak dikenal: ${type}`);
            }
            log.push({ step: 'assert', action: `check_${type}`, check_id: checkId, expected, status: 'ok' });
        } catch (error) {
            log.push({
                step: 'assert',
                action: `check_${type}`,
                check_id: checkId,
                expected,
                status: 'failed',
                message: shortError(error),
            });
            throw new Error(`Pengecekan ${checkNumber} (${type}) gagal: ${shortError(error)}`);
        }
    }
}

async function runAccessibility(config, page, log) {
    if (!config.accessibility_enabled) {
        return null;
    }
    try {
        const { createRequire } = await import('node:module');
        const require = createRequire(import.meta.url);
        const axePath = require.resolve('axe-core/axe.min.js');
        await page.addScriptTag({ path: axePath });
        const results = await page.evaluate(async () => {
            if (!window.axe || typeof window.axe.run !== 'function') {
                return null;
            }
            return await window.axe.run(document, { resultTypes: ['violations'] });
        });
        const violations = (results && Array.isArray(results.violations) ? results.violations : []).map((violation) => ({
            id: violation.id,
            impact: violation.impact,
            description: violation.description,
            help: violation.help,
            nodes: Array.isArray(violation.nodes) ? violation.nodes.length : 0,
        }));
        log.push({ step: 'accessibility', action: 'axe', status: violations.length ? 'failed' : 'ok', violations: violations.length });
        return violations;
    } catch (error) {
        log.push({ step: 'accessibility', action: 'axe', status: 'skipped', message: shortError(error) });
        return null;
    }
}

export async function runPlayback(config, options = {}) {
    const steps = Array.isArray(config.steps) ? config.steps : [];
    const startedAt = Date.now();
    const timeoutMs = Math.max(5000, Number(options.timeoutMs || process.env.AUTOMATION_TEST_TIMEOUT) || 120000);
    const deadline = startedAt + timeoutMs;
    const headless = resolveHeadless(options);
    // Saat jendela browser terlihat, beri jeda singkat agar hasil akhir bisa dilihat pengguna.
    const closeDelayMs = headless
        ? 0
        : Math.max(0, Number(options.closeDelayMs ?? process.env.AUTOMATION_CLOSE_DELAY_MS ?? 3000));
    const log = [];
    let status = 'passed';
    let message = 'Semua langkah berhasil dijalankan.';
    let screenshot = null;
    let accessibility = null;
    let browser;

    try {
        if (!config.start_url) {
            throw new Error('URL awal rekaman kosong.');
        }
        if (steps.length === 0) {
            throw new Error('Rekaman belum berisi langkah.');
        }

        browser = await chromium.launch({ headless });
        const context = await browser.newContext({ viewport: { width: 1366, height: 850 } });
        const page = await context.newPage();

        await page.goto(config.start_url, { waitUntil: 'domcontentloaded', timeout: 45000 });

        const stepTimeout = Math.max(1000, Number(process.env.AUTOMATION_STEP_TIMEOUT) || 15000);
        let index = 0;
        for (const step of steps) {
            index++;
            if (Date.now() > deadline) {
                throw new Error(`Melebihi batas waktu uji (${Math.round(timeoutMs / 1000)} detik).`);
            }
            const locator = step.selector ? page.locator(step.selector).first() : null;
            try {
                if (step.action !== 'wait') {
                    if (!locator) {
                        throw new Error('Selector kosong.');
                    }
                    // Tunggu elemen tampil dulu sebelum beraksi agar halaman sempat memuat.
                    try {
                        await locator.waitFor({ state: 'visible', timeout: stepTimeout });
                    } catch {
                        throw new Error(
                            `Elemen tidak ditemukan atau tidak tampil dalam ${Math.round(stepTimeout / 1000)} detik: ${step.selector}`
                        );
                    }
                }
                switch (step.action) {
                    case 'wait':
                        await page.waitForTimeout(Math.min(60000, Math.max(0, Number(step.value) || 1000)));
                        break;
                    case 'click':
                        await locator.click({ timeout: stepTimeout });
                        break;
                    case 'fill':
                        await locator.fill(String(step.value ?? ''), { timeout: stepTimeout });
                        break;
                    case 'select':
                        await locator.selectOption(String(step.value ?? ''), { timeout: stepTimeout });
                        break;
                    case 'check':
                        await locator.check({ timeout: stepTimeout });
                        break;
                    case 'uncheck':
                        await locator.uncheck({ timeout: stepTimeout });
                        break;
                    case 'press':
                        await locator.press(step.key || 'Enter', { timeout: stepTimeout });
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
                // Simpan screenshot saat langkah gagal untuk evidence.
                screenshot = await page.screenshot({ type: 'png', fullPage: false }).catch(() => null);
                throw new Error(`Langkah ${index} (${step.action} ${step.selector ?? '-'}) gagal: ${detail}`);
            }
        }

        await checkAssertions(config, page, log);

        if (config.accessibility_enabled) {
            accessibility = await runAccessibility(config, page, log);
            const serious = (accessibility || []).filter((violation) =>
                ['critical', 'serious'].includes(String(violation.impact || ''))
            );
            if (serious.length > 0) {
                throw new Error(
                    `Aksesibilitas gagal: ${serious.length} pelanggaran serius/kritis (${serious.slice(0, 3).map((v) => v.id).join(', ')})`
                );
            }
        }

        screenshot = await page.screenshot({ type: 'png', fullPage: false }).catch(() => null);
    } catch (error) {
        status = 'failed';
        message = shortError(error);
    } finally {
        if (browser) {
            if (closeDelayMs > 0) {
                await new Promise((resolve) => setTimeout(resolve, closeDelayMs));
            }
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
        accessibility,
    };
}

async function runWithRetries(config, options) {
    const maxRetries = Math.max(0, Math.min(5, Number(config.retry_count) || 0));
    let attempts = 0;
    let payload;

    do {
        attempts++;
        payload = await runPlayback(config, options);
        if (payload.status === 'passed') {
            break;
        }
    } while (attempts <= maxRetries);

    payload.attempts = attempts;
    return payload;
}

export async function executeRecording(api, token, options = {}) {
    const startedAt = Date.now();
    let baseConfig;

    try {
        baseConfig = await fetchRecordingConfig(api, token, options.runId ? { run_id: options.runId } : {});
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

    const pending = Array.isArray(baseConfig.pending_runs) ? baseConfig.pending_runs : [];

    if (pending.length === 0) {
        const payload = await runWithRetries(baseConfig, options);
        await sendRecordingResult(api, token, payload, payload.screenshot);
        return payload;
    }

    let lastPayload = null;
    let allPassed = true;

    for (const run of pending) {
        let config = baseConfig;
        try {
            config = await fetchRecordingConfig(api, token, { run_id: run.run_id });
        } catch {
            config = baseConfig;
        }
        const payload = await runWithRetries(config, options);
        payload.run_id = run.run_id;
        lastPayload = payload;
        if (payload.status !== 'passed') {
            allPassed = false;
        }
        await sendRecordingResult(api, token, payload, payload.screenshot);
    }

    const summary = lastPayload || {
        status: 'failed',
        message: 'Tidak ada run yang dijalankan.',
        duration_ms: Date.now() - startedAt,
        steps_total: 0,
        log: [],
    };
    summary.status = allPassed ? 'passed' : 'failed';

    return summary;
}
