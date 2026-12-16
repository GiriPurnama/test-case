/**
 * Penjalan uji otomatis massal: menjalankan semua rekaman dalam satu batch
 * satu per satu.
 *
 *   node scripts/automation/run-batch.mjs --token=<batch_token> --api=<base_url> [--headed|--headless]
 */
import { executeRecording, headlessFromArgs, shortError } from './playback.mjs';

const args = Object.fromEntries(
    process.argv.slice(2).map((arg) => {
        const clean = arg.replace(/^--/, '');
        const index = clean.indexOf('=');
        return index === -1 ? [clean, 'true'] : [clean.slice(0, index), clean.slice(index + 1)];
    })
);

const { token, api } = args;

if (!token || !api) {
    console.error('Pemakaian: node run-batch.mjs --token=... --api=...');
    process.exit(1);
}

const base = `${api.replace(/\/$/, '')}/api/automation/batches/${token}`;
const timeoutMs = Math.max(5000, Number(process.env.AUTOMATION_TEST_TIMEOUT) || 120000);
const headless = headlessFromArgs(args);
let exitCode = 0;

try {
    const response = await fetch(base, { headers: { Accept: 'application/json' } });
    if (!response.ok) {
        throw new Error(`Konfigurasi batch tidak dapat diambil (HTTP ${response.status}).`);
    }
    const data = await response.json();
    const recordings = Array.isArray(data.recordings) ? data.recordings : [];

    console.log(`[batch] ${recordings.length} rekaman akan dijalankan.`);

    let number = 0;
    for (const item of recordings) {
        if (!item || !item.token) {
            continue;
        }
        number++;
        console.log(`[batch] (${number}/${recordings.length}) menjalankan rekaman...`);
        const result = await executeRecording(api, item.token, { timeoutMs, headless });
        console.log(`[batch] (${number}/${recordings.length}) ${result.status}: ${result.message}`);
        if (result.status !== 'passed') {
            exitCode = 1;
        }
    }
} catch (error) {
    console.error(shortError(error));
    exitCode = 1;
}

process.exitCode = exitCode;
