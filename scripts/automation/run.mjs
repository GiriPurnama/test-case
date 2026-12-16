/**
 * Penjalan ulang langkah uji otomatis untuk satu test case.
 *
 *   node scripts/automation/run.mjs --token=<token> --api=<base_url> [--headed|--headless]
 *
 * Mengambil URL awal, langkah rekaman, dan pengecekan hasil dari aplikasi,
 * menjalankannya dengan Playwright (jendela terlihat bila --headed), lalu
 * mengirim hasil + screenshot.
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
    console.error('Pemakaian: node run.mjs --token=... --api=... [--headed|--headless]');
    process.exit(1);
}

try {
    const result = await executeRecording(api, token, { headless: headlessFromArgs(args) });
    process.exitCode = result.status === 'passed' ? 0 : 1;
} catch (error) {
    console.error(shortError(error));
    process.exitCode = 1;
}
