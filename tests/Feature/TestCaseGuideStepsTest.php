<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TestCaseGuideStepsTest extends TestCase
{
    use RefreshDatabase;

    public function test_guide_steps_can_be_reordered_and_captioned(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['result' => TestCaseModel::RESULT_PASSED]);

        $first = $case->evidences()->create([
            'path' => 'evidence/'.$case->id.'/satu.png',
            'original_name' => 'satu.png',
            'guide_order' => 1,
        ]);
        $second = $case->evidences()->create([
            'path' => 'evidence/'.$case->id.'/dua.png',
            'original_name' => 'dua.png',
            'guide_order' => 2,
        ]);

        Storage::disk('local')->put($first->path, 'x');
        Storage::disk('local')->put($second->path, 'x');

        $this->actingAs($user)
            ->get(route('test-cases.guide-steps.edit', $case))
            ->assertOk()
            ->assertSee('Urutan &amp; Caption Manual Guide', false);

        $this->actingAs($user)->put(route('test-cases.guide-steps.update', $case), [
            'steps' => [
                $first->id => ['caption' => 'Buka halaman utama', 'order' => 2],
                $second->id => ['caption' => 'Klik tombol simpan', 'order' => 1],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('test_case_evidence', [
            'id' => $first->id,
            'guide_caption' => 'Buka halaman utama',
            'guide_order' => 2,
        ]);
        $this->assertDatabaseHas('test_case_evidence', [
            'id' => $second->id,
            'guide_caption' => 'Klik tombol simpan',
            'guide_order' => 1,
        ]);

        $this->assertSame($second->id, $case->fresh()->evidences->first()->id);
    }

    public function test_all_evidence_can_be_downloaded_as_zip(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['test_id' => 'ZIP-01']);

        foreach (['satu.png', 'dua.png'] as $name) {
            $path = 'evidence/'.$case->id.'/'.$name;
            Storage::disk('local')->put($path, 'isi-'.$name);

            $case->evidences()->create([
                'path' => $path,
                'original_name' => $name,
            ]);
        }

        $response = $this->actingAs($user)->get(route('test-cases.evidence.zip', $case));

        $response->assertOk();
        $this->assertSame('application/zip', $response->headers->get('content-type'));
        $this->assertStringContainsString('evidence-zip-01.zip', (string) $response->headers->get('content-disposition'));

        $path = $response->baseResponse->getFile()->getPathname();
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($path));
        $this->assertSame(2, $zip->numFiles);
        $zip->close();
    }

    public function test_zip_is_not_available_without_evidence(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)
            ->get(route('test-cases.evidence.zip', $case))
            ->assertNotFound();

        $this->assertSame(0, TestCaseEvidence::count());
    }
}
