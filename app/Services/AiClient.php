<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Klien AI generik yang kompatibel dengan endpoint /chat/completions
 * (OpenAI, OpenRouter, Groq, DeepSeek, MiniMax, Ollama, dan lainnya).
 *
 * Konfigurasi diambil dari config('services.ai') yang dapat diisi lewat
 * .env (AI_API_KEY, AI_BASE_URL, AI_MODEL) atau halaman Pengaturan Integrasi.
 */
class AiClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.ai.key')) && filled(config('services.ai.base_url'));
    }

    public function model(): string
    {
        return (string) config('services.ai.model', 'gpt-4o-mini');
    }

    /**
     * Kirim percakapan dan kembalikan teks jawaban model.
     */
    public function chat(string $system, string $user, int $maxTokens = 1200, float $temperature = 0.3): string
    {
        $key = (string) config('services.ai.key');
        $baseUrl = rtrim((string) config('services.ai.base_url'), '/');

        if ($key === '' || $baseUrl === '') {
            throw new RuntimeException('AI belum dikonfigurasi. Isi AI_API_KEY dan AI_BASE_URL pada .env atau Pengaturan Integrasi.');
        }

        try {
            $response = Http::withToken($key)
                ->acceptJson()
                ->timeout((int) config('services.ai.timeout', 90))
                ->post($baseUrl.'/chat/completions', [
                    'model' => $this->model(),
                    'messages' => [
                        ['role' => 'system', 'content' => $system],
                        ['role' => 'user', 'content' => $user],
                    ],
                    'temperature' => $temperature,
                    'max_tokens' => $maxTokens,
                ]);
        } catch (ConnectionException $exception) {
            throw new RuntimeException('Tidak dapat menghubungi layanan AI: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new RuntimeException(
                'Layanan AI error (HTTP '.$response->status().'): '.Str::limit(trim($response->body()), 200)
            );
        }

        $content = data_get($response->json(), 'choices.0.message.content');

        if (is_array($content)) {
            $content = collect($content)->map(fn ($part) => is_array($part) ? ($part['text'] ?? '') : (string) $part)->implode('');
        }

        if (! is_string($content) || trim($content) === '') {
            throw new RuntimeException('Layanan AI tidak mengembalikan jawaban.');
        }

        return trim($content);
    }

    /**
     * Minta jawaban JSON dan dekode menjadi array.
     *
     * @return array<string, mixed>
     */
    public function chatJson(string $system, string $user, int $maxTokens = 1200): array
    {
        $content = $this->chat($system, $user, $maxTokens, 0.2);
        $content = trim($content);

        if (preg_match('/```(?:json)?\s*(.*?)```/s', $content, $matches)) {
            $content = trim($matches[1]);
        }

        $decoded = json_decode($content, true);

        if (! is_array($decoded)) {
            $start = strpos($content, '{');
            $end = strrpos($content, '}');

            if ($start !== false && $end !== false && $end > $start) {
                $decoded = json_decode(substr($content, $start, $end - $start + 1), true);
            }
        }

        if (! is_array($decoded)) {
            throw new RuntimeException('Jawaban AI bukan JSON yang valid.');
        }

        return $decoded;
    }
}
