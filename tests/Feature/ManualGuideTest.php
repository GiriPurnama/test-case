<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestProject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ManualGuideTest extends TestCase
{
    use RefreshDatabase;

    public function test_manual_guide_page_defaults_to_passed_cases_with_screenshots(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $withScreenshot = $this->caseWithScreenshot('GUIDE-PASS', TestCaseModel::RESULT_PASSED);
        $this->caseWithScreenshot('GUIDE-FAIL', TestCaseModel::RESULT_FAILED);

        TestCaseModel::factory()->create([
            'test_id' => 'GUIDE-NOIMG',
            'result' => TestCaseModel::RESULT_PASSED,
        ]);

        $this->actingAs($user)
            ->get(route('manual-guide.index'))
            ->assertOk()
            ->assertSee('GUIDE-PASS')
            ->assertDontSee('GUIDE-FAIL')
            ->assertDontSee('GUIDE-NOIMG');

        $this->actingAs($user)
            ->get(route('manual-guide.index', ['result' => 'all']))
            ->assertOk()
            ->assertSee('GUIDE-PASS')
            ->assertSee('GUIDE-FAIL')
            ->assertDontSee('GUIDE-NOIMG');

        $this->assertSame(TestCaseModel::RESULT_PASSED, $withScreenshot->result);
    }

    public function test_pdf_manual_guide_is_generated(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = $this->caseWithScreenshot('GUIDE-PDF', TestCaseModel::RESULT_PASSED);

        $response = $this->actingAs($user)->get(route('manual-guide.download', [
            'ids' => [$case->id],
            'format' => 'pdf',
            'title' => 'Panduan Uji PDF',
        ]));

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('content-type'));

        $content = (string) $response->streamedContent();

        $this->assertStringStartsWith('%PDF-', $content);
        $this->assertGreaterThan(1000, strlen($content));
    }

    public function test_pptx_manual_guide_is_generated(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = $this->caseWithScreenshot('GUIDE-PPTX', TestCaseModel::RESULT_PASSED);

        $response = $this->actingAs($user)->get(route('manual-guide.download', [
            'ids' => [$case->id],
            'format' => 'pptx',
            'title' => 'Panduan Uji PPTX',
        ]));

        $response->assertOk();
        $this->assertStringContainsString('presentationml', (string) $response->headers->get('content-type'));
        $this->assertStringContainsString('.pptx', (string) $response->headers->get('content-disposition'));

        $path = $response->baseResponse->getFile()->getPathname();
        $this->assertFileExists($path);
        $this->assertSame('PK', substr((string) file_get_contents($path), 0, 2));
        $this->assertGreaterThan(5000, filesize($path));
    }

    public function test_manual_guide_requires_screenshot_evidence(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_PASSED]);

        $this->actingAs($user)
            ->from(route('manual-guide.index'))
            ->get(route('manual-guide.download', [
                'ids' => [$case->id],
                'format' => 'pdf',
            ]))
            ->assertRedirect(route('manual-guide.index'))
            ->assertSessionHasErrors('ids');
    }

    private function caseWithScreenshot(string $testId, string $result): TestCaseModel
    {
        $project = TestProject::factory()->create();

        $case = TestCaseModel::factory()->create([
            'test_project_id' => $project->id,
            'test_id' => $testId,
            'module' => 'Modul Panduan',
            'function_name' => 'Fungsi '.$testId,
            'script_test' => 'Skenario '.$testId,
            'procedure_test' => "1. Langkah pertama.\n2. Langkah kedua.",
            'expected_result' => 'Hasil sesuai harapan.',
            'result' => $result,
            'tester_name' => 'Tester Panduan',
            'test_date' => '2026-12-09',
        ]);

        $this->actingAs(User::factory()->create());

        $this->post(route('test-cases.evidence.store', $case), [
            'files' => [UploadedFile::fake()->image($testId.'.png', 800, 500)],
        ]);

        return $case->refresh();
    }
}
