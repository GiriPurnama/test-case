<?php

namespace App\Http\Controllers;

use App\Models\Requirement;
use App\Models\TestCase;
use App\Models\TestProject;
use App\Models\UatFinding;
use App\Services\AiClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

class AiAssistantController extends Controller
{
    /**
     * Generate draft test case dari requirement memakai AI.
     */
    public function generateTestCase(Request $request, AiClient $ai): JsonResponse
    {
        $data = $request->validate([
            'requirement_id' => ['nullable', 'integer', 'exists:requirements,id'],
            'project_id' => ['nullable', 'integer', 'exists:test_projects,id'],
            'module' => ['nullable', 'string', 'max:255'],
            'function_name' => ['nullable', 'string', 'max:255'],
            'script_test' => ['nullable', 'string', 'max:2000'],
        ]);

        if (! $ai->isConfigured()) {
            return response()->json([
                'message' => 'AI belum dikonfigurasi. Isi AI_API_KEY dan AI_BASE_URL di .env atau Pengaturan Integrasi.',
            ], 422);
        }

        if (! config('uat.ai_send_project_data')) {
            return response()->json([
                'message' => 'Pengiriman data proyek ke AI eksternal nonaktif. Set AI_SEND_PROJECT_DATA=true di .env bila Anda setuju.',
            ], 422);
        }

        $requirement = ! empty($data['requirement_id']) ? Requirement::query()->find($data['requirement_id']) : null;
        $project = ! empty($data['project_id']) ? TestProject::query()->find($data['project_id']) : $requirement?->project;

        if ($requirement && $requirement->project && ! $requirement->project->isVisibleTo($request->user())) {
            abort(403, 'Requirement tidak dapat diakses.');
        }

        if ($project && ! $project->isVisibleTo($request->user())) {
            abort(403, 'Proyek tidak dapat diakses.');
        }

        if (! $requirement && trim((string) ($data['script_test'] ?? '')) === '') {
            return response()->json([
                'message' => 'Pilih requirement atau isi skenario terlebih dahulu.',
            ], 422);
        }

        $lines = [
            'Buat draft test case UAT dalam bahasa Indonesia.',
            'Balas HANYA dengan JSON valid tanpa markdown, dengan kunci: module, function_name, script_test, procedure_test, expected_result.',
            'procedure_test berisi langkah bernomor dipisah baris baru (1. ..., 2. ..., dst).',
            '',
            'Aplikasi: '.($project?->application_name ?: $project?->name ?: '-'),
        ];

        if ($requirement) {
            $lines[] = 'Kode Requirement: '.$requirement->code;
            $lines[] = 'Judul Requirement: '.$requirement->title;
            $lines[] = 'Deskripsi: '.Str::limit((string) $requirement->description, 1200);
            $criteria = $requirement->acceptance_criteria ?? [];
            if ($criteria !== []) {
                $lines[] = 'Kriteria Penerimaan:';
                foreach ($criteria as $criterion) {
                    $lines[] = '- '.$criterion;
                }
            }
        }

        if (! empty($data['module'])) {
            $lines[] = 'Modul yang diinginkan: '.$data['module'];
        }
        if (! empty($data['function_name'])) {
            $lines[] = 'Fungsi yang diinginkan: '.$data['function_name'];
        }
        if (! empty($data['script_test'])) {
            $lines[] = 'Skenario awal: '.Str::limit($data['script_test'], 800);
        }

        try {
            $result = $ai->chatJson(
                'Anda adalah QA engineer senior yang menulis test case UAT yang jelas, spesifik, dan dapat diuji. Jawab hanya JSON valid.',
                implode("\n", $lines),
                1200,
            );
        } catch (RuntimeException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        return response()->json([
            'module' => (string) ($result['module'] ?? $data['module'] ?? ''),
            'function_name' => (string) ($result['function_name'] ?? $data['function_name'] ?? ''),
            'script_test' => (string) ($result['script_test'] ?? ''),
            'procedure_test' => (string) ($result['procedure_test'] ?? ''),
            'expected_result' => (string) ($result['expected_result'] ?? ''),
        ]);
    }

    /**
     * Cari temuan yang mirip dengan judul/deskripsi yang sedang diisi.
     */
    public function similarFindings(Request $request, AiClient $ai): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'exclude_id' => ['nullable', 'integer'],
        ]);

        $candidates = UatFinding::query()
            ->visibleTo($request->user())
            ->when(! empty($data['exclude_id']), fn ($query, $id) => $query->where('id', '!=', $id))
            ->orderByDesc('id')
            ->limit(80)
            ->get(['id', 'title', 'description', 'status', 'severity']);

        if ($candidates->isEmpty()) {
            return response()->json(['matches' => [], 'source' => 'none']);
        }

        $matches = [];
        $source = 'local';

        if ($ai->isConfigured() && config('uat.ai_send_project_data')) {
            $list = $candidates->map(fn (UatFinding $finding) => [
                'id' => $finding->id,
                'title' => $finding->title,
                'description' => Str::limit((string) $finding->description, 300),
            ])->values()->all();

            $prompt = "Temuan baru:\nJudul: {$data['title']}\nDeskripsi: ".Str::limit((string) ($data['description'] ?? ''), 1000)
                ."\n\nDaftar temuan yang sudah ada (JSON):\n".json_encode($list, JSON_UNESCAPED_UNICODE)
                ."\n\nTentukan temuan mana yang kemungkinan duplikat atau mirip. Balas HANYA JSON valid: {\"matches\":[{\"id\":123,\"score\":0-100,\"reason\":\"alasan singkat\"}]}. Maksimal 5, urutkan dari paling mirip. Kosongkan array bila tidak ada.";

            try {
                $result = $ai->chatJson(
                    'Anda membantu QA menemukan temuan duplikat. Jawab hanya JSON valid.',
                    $prompt,
                    900,
                );
                $source = 'ai';
                $validIds = $candidates->pluck('id')->all();

                foreach ((array) ($result['matches'] ?? []) as $match) {
                    $id = (int) ($match['id'] ?? 0);
                    $score = (int) ($match['score'] ?? 0);
                    if (in_array($id, $validIds, true) && $score >= 30) {
                        $matches[$id] = ['score' => min(100, $score), 'reason' => (string) ($match['reason'] ?? '')];
                    }
                }
            } catch (RuntimeException) {
                $matches = [];
            }
        }

        if ($matches === []) {
            $source = 'local';
            $needle = $this->tokens($data['title'].' '.($data['description'] ?? ''));

            foreach ($candidates as $finding) {
                $haystack = $this->tokens($finding->title.' '.($finding->description ?? ''));
                if ($needle === [] || $haystack === []) {
                    continue;
                }
                $intersection = array_intersect($needle, $haystack);
                $union = array_unique(array_merge($needle, $haystack));
                $score = (int) round(count($intersection) / max(1, count($union)) * 100);

                if ($score >= 25) {
                    $matches[$finding->id] = ['score' => $score, 'reason' => 'Kata kunci mirip: '.implode(', ', array_slice($intersection, 0, 5))];
                }
            }

            arsort($matches);
            $matches = array_slice($matches, 0, 5, true);
        }

        $findings = $candidates->keyBy('id');

        $payload = collect($matches)
            ->filter(fn ($match, $id) => $findings->has($id))
            ->map(function ($match, $id) use ($findings) {
                $finding = $findings->get($id);

                return [
                    'id' => $finding->id,
                    'title' => $finding->title,
                    'status' => $finding->status,
                    'status_label' => $finding->statusLabel(),
                    'severity' => $finding->severityLabel(),
                    'score' => $match['score'],
                    'reason' => $match['reason'],
                    'url' => route('findings.show', $finding),
                ];
            })
            ->values()
            ->all();

        return response()->json(['matches' => $payload, 'source' => $source]);
    }

    /**
     * @return array<int, string>
     */
    private function tokens(string $text): array
    {
        $stop = ['yang', 'dan', 'di', 'ke', 'dari', 'untuk', 'pada', 'dengan', 'tidak', 'saat', 'ini', 'itu', 'atau', 'the', 'and', 'for', 'with', 'when', 'tidak', 'bisa', 'dapat', 'akan', 'sudah', 'belum', 'ada', 'tidak'];

        $words = preg_split('/[^\p{L}\p{N}]+/u', Str::lower($text)) ?: [];

        return array_values(array_unique(array_filter($words, fn ($word) => mb_strlen($word) >= 3 && ! in_array($word, $stop, true))));
    }
}
