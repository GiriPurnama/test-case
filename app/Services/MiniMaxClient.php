<?php

namespace App\Services;

use App\Models\TestCase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

class MiniMaxClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.minimax.key')) || app(AiClient::class)->isConfigured();
    }

    /**
     * Minta langkah manual guide yang ramah pengguna dari MiniMax M3.
     */
    public function manualSteps(TestCase $case): string
    {
        $key = (string) config('services.minimax.key');

        if ($key === '') {
            $ai = app(AiClient::class);

            if ($ai->isConfigured()) {
                return $ai->chat(
                    'Anda adalah technical writer berpengalaman. Tulis panduan penggunaan aplikasi dalam bahasa Indonesia yang jelas, ringkas, dan berurutan. Jangan memakai markdown, bullet bertanda, atau penjelasan pembuka/penutup.',
                    $this->prompt($case),
                    800,
                );
            }

            throw new RuntimeException('AI belum dikonfigurasi. Isi AI_API_KEY dan AI_BASE_URL (atau MINIMAX_API_KEY) pada .env.');
        }

        $model = (string) config('services.minimax.model', 'MiniMax-M3');
        $baseUrl = rtrim((string) config('services.minimax.base_url'), '/');

        $prompt = $this->prompt($case);

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout((int) config('services.minimax.timeout', 90))
                ->post($baseUrl.'/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        [
                            'role' => 'system',
                            'content' => 'Anda adalah technical writer berpengalaman. Tulis panduan penggunaan aplikasi dalam bahasa Indonesia yang jelas, ringkas, dan berurutan. Jangan memakai markdown, bullet bertanda, atau penjelasan pembuka/penutup.',
                        ],
                        ['role' => 'user', 'content' => $prompt],
                    ],
                    'temperature' => 0.3,
                    'max_tokens' => 800,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Tidak dapat menghubungi MiniMax: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'MiniMax API error (HTTP '.$response->status().'): '.Str::limit(trim($response->body()), 200)
            );
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('MiniMax tidak mengembalikan narasi langkah.');
        }

        return trim($content);
    }

    private function prompt(TestCase $case): string
    {
        $lines = [
            'Buat langkah-langkah manual guide untuk fitur aplikasi berikut.',
            'Gunakan 3 sampai 8 langkah bernomor. Setiap langkah satu baris, mulai dengan "1. ", "2. ", dan seterusnya.',
            'Fokus pada tindakan pengguna di aplikasi. Jangan mengarang menu yang tidak disebutkan.',
            '',
            'Aplikasi: '.($case->project?->application_name ?: $case->project?->name ?: '-'),
            'Modul: '.($case->module ?: '-'),
            'Fungsi: '.($case->function_name ?: '-'),
            'Test ID: '.($case->test_id ?: '-'),
            'Skenario: '.Str::limit((string) $case->script_test, 800),
            'Langkah pengujian asli: '.Str::limit((string) $case->procedure_test, 1200),
            'Hasil yang diharapkan: '.Str::limit((string) $case->expected_result, 800),
            'Jumlah screenshot: '.$case->evidences->filter->isImage()->count(),
        ];

        return implode("\n", $lines);
    }
}
