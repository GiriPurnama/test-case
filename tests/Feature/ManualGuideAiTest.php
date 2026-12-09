<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualGuideAiTest extends TestCase
{
    use RefreshDatabase;

    public function test_ai_narration_is_used_when_minimax_key_is_set(): void
    {
        Storage::fake('local');
        config([
            'services.minimax.key' => 'kunci-uji',
            'services.minimax.base_url' => 'https://api.minimax.io/v1',
            'services.minimax.model' => 'MiniMax-M3',
        ]);

        Http::fake([
            'api.minimax.io/*' => Http::response([
                'choices' => [
                    ['message' => ['content' => "1. Buka menu utama.\n2. Pilih fitur yang diuji.\n3. Tekan tombol simpan."]],
                ],
            ], 200),
        ]);

        $case = $this->caseWithScreenshot('AI-GUIDE');

        $response = $this->actingAs(User::factory()->create())->get(route('manual-guide.download', [
            'ids' => [$case->id],
            'format' => 'pdf',
            'narration' => 'ai',
        ]));

        $response->assertOk();
        $this->assertStringStartsWith('%PDF-', (string) $response->streamedContent());

        Http::assertSent(function ($request) {
            return str_ends_with($request->url(), '/chat/completions')
                && $request['model'] === 'MiniMax-M3'
                && str_contains(json_encode($request['messages']), 'AI-GUIDE');
        });
    }

    public function test_ai_narration_without_key_returns_error(): void
    {
        Storage::fake('local');
        config(['services.minimax.key' => null]);

        $case = $this->caseWithScreenshot('AI-NOKEY');

        $this->actingAs(User::factory()->create())
            ->from(route('manual-guide.index'))
            ->get(route('manual-guide.download', [
                'ids' => [$case->id],
                'format' => 'pdf',
                'narration' => 'ai',
            ]))
            ->assertRedirect(route('manual-guide.index'))
            ->assertSessionHasErrors('ai');
    }

    private function caseWithScreenshot(string $testId): TestCaseModel
    {
        $project = TestProject::factory()->create();

        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => $testId,
            'module' => 'Modul AI',
            'function_name' => 'Fungsi '.$testId,
            'script_test' => 'Skenario '.$testId,
            'procedure_test' => "1. Buka menu.\n2. Pilih fitur.",
            'expected_result' => 'Fitur berjalan.',
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
        ]);

        $this->actingAs(User::factory()->create());

        $this->post(route('test-cases.evidence.store', $case), [
            'files' => [UploadedFile::fake()->image($testId.'.png', 800, 500)],
        ]);

        return $case->refresh();
    }
}
