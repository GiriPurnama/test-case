<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TestCaseEvidenceTest extends TestCase
{
    use RefreshDatabase;

    public function test_multiple_evidence_files_can_be_managed(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['test_id' => 'EVID-01']);

        $this->actingAs($user)->post(route('test-cases.evidence.store', $case), [
            'files' => [
                UploadedFile::fake()->image('bukti.png')->size(100),
                UploadedFile::fake()->create('laporan.pdf', 100, 'application/pdf'),
            ],
        ])->assertRedirect();

        $case->refresh()->load('evidences');

        $this->assertCount(2, $case->evidences);

        foreach ($case->evidences as $evidence) {
            Storage::disk('local')->assertExists($evidence->path);
        }

        $image = $case->evidences->firstWhere('original_name', 'bukti.png');
        $pdf = $case->evidences->firstWhere('original_name', 'laporan.pdf');

        $this->assertNotNull($image);
        $this->assertNotNull($pdf);
        $this->assertTrue($image->isImage());
        $this->assertTrue($pdf->isPdf());

        $this->actingAs($user)
            ->get(route('test-cases.evidence.preview', [$case, $image]))
            ->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeader('content-disposition', 'inline; filename="bukti.png"');

        $this->actingAs($user)
            ->get(route('test-cases.evidence.download', [$case, $pdf]))
            ->assertOk();

        $this->actingAs($user)
            ->delete(route('test-cases.evidence.destroy', [$case, $image]))
            ->assertRedirect();

        $this->assertDatabaseMissing('test_case_evidence', ['id' => $image->id]);
        Storage::disk('local')->assertMissing($image->path);
        $this->assertSame(1, TestCaseEvidence::where('test_case_id', $case->id)->count());
    }

    public function test_evidence_of_another_case_cannot_be_accessed(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();
        $otherCase = TestCaseModel::factory()->create();

        $evidence = $otherCase->evidences()->create([
            'path' => 'evidence/'.$otherCase->id.'/rahasia.png',
            'original_name' => 'rahasia.png',
        ]);

        $this->actingAs($user)
            ->get(route('test-cases.evidence.preview', [$case, $evidence]))
            ->assertNotFound();

        $this->actingAs($user)
            ->delete(route('test-cases.evidence.destroy', [$case, $evidence]))
            ->assertNotFound();
    }

    public function test_upload_is_rejected_when_the_evidence_quota_is_exceeded(): void
    {
        Storage::fake('local');
        config(['uat.evidence_quota_mb' => 1]);

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $case->evidences()->create([
            'path' => 'evidence/'.$case->id.'/lama.png',
            'original_name' => 'lama.png',
            'size' => 900 * 1024,
        ]);

        $this->actingAs($user)->post(route('test-cases.evidence.store', $case), [
            'files' => [UploadedFile::fake()->create('baru.pdf', 300, 'application/pdf')],
        ])->assertSessionHasErrors('files');

        $this->assertSame(1, TestCaseEvidence::where('test_case_id', $case->id)->count());
    }

    public function test_upload_passes_when_the_quota_is_disabled(): void
    {
        Storage::fake('local');
        config(['uat.evidence_quota_mb' => 0]);

        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)->post(route('test-cases.evidence.store', $case), [
            'files' => [UploadedFile::fake()->create('besar.pdf', 900, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $this->assertSame(1, TestCaseEvidence::where('test_case_id', $case->id)->count());
    }
}
