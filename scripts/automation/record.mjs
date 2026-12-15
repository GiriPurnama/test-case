/**
 * Perekam langkah uji manual.
 *
 * Dibuka oleh aplikasi TestFlow (tombol "Mulai Rekam"):
 *   node scripts/automation/record.mjs --token=<token> --url=<start_url> --api=<base_url>
 *
 * Browser Chromium terbuka. Semua klik, isian input, pilihan dropdown, centang,
 * dan tombol Enter dicatat lalu dikirim ke aplikasi. Klik "Selesai Rekam" untuk
 * mengakhiri perekaman.
 */
import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const args = Object.fromEntries(
    process.argv.slice(2).map((arg) => {
        const clean = arg.replace(/^--/, '');
        const index = clean.indexOf('=');
        return index === -1 ? [clean, 'true'] : [clean.slice(0, index), clean.slice(index + 1)];
    })
);

const { token, url, api } = args;

if (!token || !url || !api) {
    console.error('Pemakaian: node record.mjs --token=... --url=... --api=...');
    process.exit(1);
}

const base = `${api.replace(/\/$/, '')}/api/automation/recordings/${token}`;
let finished = false;
let queue = Promise.resolve();

async function postJson(path, body) {
    try {
        const response = await fetch(base + path, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
            body: JSON.stringify(body),
        });
        return response.ok;
    } catch (error) {
        console.error('Gagal menghubungi aplikasi:', error.message);
        return false;
    }
}

function finish(status, error = null) {
    if (finished) {
        return queue;
    }
    finished = true;
    queue = queue.then(() => postJson('/finish', { status, error }));
    return queue;
}

const initScript = readFileSync(new URL("./recorder-init.js", import.meta.url), "utf8");

let browser;
try {
    browser = await chromium.launch({ headless: false });
    const context = await browser.newContext({ viewport: { width: 1366, height: 850 } });

    await context.exposeBinding('__testflowRecord', (_source, step) => {
        queue = queue.then(async () => {
            await postJson('/steps', { step });
        });
        return queue;
    });

    await context.exposeBinding('__testflowFinish', async () => {
        await finish('recorded');
        await browser.close();
    });

    await context.addInitScript({ content: initScript });

    const page = await context.newPage();
    page.on('dialog', (dialog) => dialog.accept().catch(() => {}));

    browser.on('disconnected', async () => {
        if (!finished) {
            await finish('recorded');
        }
        process.exitCode = 0;
    });

    await page.goto(url, { waitUntil: 'domcontentloaded', timeout: 45000 });
} catch (error) {
    const message = String(error && error.message ? error.message : error).slice(0, 500);
    await finish('failed', message);
    if (browser) {
        await browser.close().catch(() => {});
    }
    process.exitCode = 1;
}
