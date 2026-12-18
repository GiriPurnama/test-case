<?php

namespace App\Http\Controllers;

use App\Models\AppSetting;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\View\View;

class IntegrationSettingsController extends Controller
{
    private const FIELDS = [
        'webhook_url',
        'finding_webhook_url',
        'minimax_api_key',
        'ai_api_key',
        'ai_base_url',
        'ai_model',
        'issue_tracker_url',
        'issue_tracker_token',
    ];

    private const SECRET_FIELDS = [
        'minimax_api_key',
        'ai_api_key',
        'issue_tracker_token',
        'api_token',
    ];

    public function index(): View
    {
        $values = [];

        foreach (array_merge(self::FIELDS, ['api_token']) as $field) {
            $values[$field] = (string) (AppSetting::query()->whereKey($field)->value('value') ?? '');
        }

        return view('settings.integrations', [
            'values' => $values,
            'secretFields' => self::SECRET_FIELDS,
            'effective' => [
                'api_token' => filled(config('uat.api_token')),
                'webhook_url' => (string) config('uat.webhook_url'),
                'finding_webhook_url' => (string) config('uat.finding_webhook_url'),
                'minimax_api_key' => filled(config('services.minimax.key')),
                'ai_api_key' => filled(config('services.ai.key')),
                'ai_base_url' => (string) config('services.ai.base_url'),
                'ai_model' => (string) config('services.ai.model'),
                'issue_tracker_url' => (string) config('uat.issue_tracker_url'),
                'issue_tracker_token' => filled(config('uat.issue_tracker_token')),
            ],
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'api_token' => ['nullable', 'string', 'max:255'],
            'webhook_url' => ['nullable', 'url', 'max:500'],
            'finding_webhook_url' => ['nullable', 'url', 'max:500'],
            'minimax_api_key' => ['nullable', 'string', 'max:255'],
            'ai_api_key' => ['nullable', 'string', 'max:255'],
            'ai_base_url' => ['nullable', 'url', 'max:500'],
            'ai_model' => ['nullable', 'string', 'max:150'],
            'issue_tracker_url' => ['nullable', 'url', 'max:500'],
            'issue_tracker_token' => ['nullable', 'string', 'max:255'],
        ]);

        foreach (array_merge(self::FIELDS, ['api_token']) as $field) {
            $value = trim((string) ($data[$field] ?? ''));

            if ($value === '' || $value === '••••••••') {
                continue;
            }

            AppSetting::updateOrCreate(['key' => $field], ['value' => $value]);
        }

        Cache::forget('app.settings.integrations');

        return back()->with('status', 'Pengaturan integrasi disimpan. Nilai baru langsung dipakai.');
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'target' => ['required', 'in:webhook_url,finding_webhook_url'],
        ]);

        $url = (string) config('uat.'.$data['target']);

        if ($url === '') {
            return back()->withErrors(['integration' => 'URL webhook belum diisi. Simpan URL dulu, lalu tes lagi.']);
        }

        try {
            $response = Http::timeout(8)
                ->acceptJson()
                ->post($url, [
                    'event' => 'integration.test',
                    'sent_at' => now()->toIso8601String(),
                    'message' => 'Tes koneksi dari TestFlow UAT.',
                ]);
        } catch (\Throwable $exception) {
            return back()->withErrors(['integration' => 'Gagal menghubungi endpoint: '.$exception->getMessage()]);
        }

        if ($response->failed()) {
            return back()->withErrors(['integration' => 'Endpoint menjawab HTTP '.$response->status().'.']);
        }

        return back()->with('status', 'Tes koneksi berhasil. Endpoint menerima data.');
    }
}
