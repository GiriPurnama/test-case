<?php

namespace Tests\Feature;

use App\Models\Requirement;
use App\Models\StepTemplate;
use App\Models\Tag;
use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseComment;
use App\Models\TestCaseVersion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseEnrichmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_comments_can_be_added_and_deleted(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)
            ->post(route('test-cases.comments.store', $case), ['body' => 'Perlu dicek ulang'])
            ->assertRedirect();

        $comment = TestCaseComment::where('test_case_id', $case->id)->firstOrFail();
        $this->assertSame('Perlu dicek ulang', $comment->body);
        $this->assertSame($user->id, $comment->user_id);

        $this->actingAs($user)
            ->delete(route('test-cases.comments.destroy', [$case, $comment]))
            ->assertRedirect();

        $this->assertDatabaseMissing('test_case_comments', ['id' => $comment->id]);
    }

    public function test_version_snapshot_is_recorded_when_test_case_is_updated(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create(['module' => 'Modul A']);

        $this->actingAs($user)->put(route('test-cases.update', $case), [
            'module' => 'Modul A',
            'test_id' => $case->test_id,
            'type' => 'Positif',
            'script_test' => 'Skenario awal',
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'build_version' => 'v1.2.0',
        ])->assertRedirect();

        $version = TestCaseVersion::where('test_case_id', $case->id)->latest('version')->first();
        $this->assertNotNull($version);
        $this->assertSame('v1.2.0', $version->snapshot['build_version']);
        $this->assertSame((int) $version->version, (int) $case->fresh()->version);
    }

    public function test_manual_version_can_be_saved(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $this->actingAs($user)
            ->post(route('test-cases.versions.store', $case))
            ->assertRedirect();

        $this->assertSame(1, TestCaseVersion::where('test_case_id', $case->id)->count());
    }

    public function test_flaky_and_regression_detection_from_runs(): void
    {
        $case = TestCaseModel::factory()->create();

        $case->runs()->create(['attempt' => 1, 'result' => TestCaseModel::RESULT_PASSED]);
        $case->runs()->create(['attempt' => 2, 'result' => TestCaseModel::RESULT_FAILED]);
        $case->runs()->create(['attempt' => 3, 'result' => TestCaseModel::RESULT_PASSED]);

        $this->assertTrue($case->fresh()->isFlaky());
        $this->assertFalse($case->fresh()->hasRegression());

        $case->runs()->create(['attempt' => 4, 'result' => TestCaseModel::RESULT_FAILED]);

        $this->assertTrue($case->fresh()->hasRegression());
    }

    public function test_steps_can_be_added_from_template_library(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $template = StepTemplate::create([
            'module' => $case->module,
            'action' => 'Buka halaman login',
            'expected_result' => 'Form login tampil',
            'created_by' => $user->id,
        ]);

        $this->actingAs($user)
            ->post(route('test-case-steps.from-template', $case), ['step_template_id' => $template->id])
            ->assertRedirect();

        $step = $case->steps()->firstOrFail();
        $this->assertSame('Buka halaman login', $step->step);
        $this->assertSame('Form login tampil', $step->expected);
    }

    public function test_bulk_assign_requirement_and_tag(): void
    {
        $user = User::factory()->create();
        $first = TestCaseModel::factory()->create();
        $second = TestCaseModel::factory()->create();
        $requirement = Requirement::create([
            'code' => 'REQ-1',
            'title' => 'Login pengguna',
        ]);
        $tag = Tag::create(['name' => 'regresi']);

        $this->actingAs($user)->post(route('test-cases.bulk-assign-requirement'), [
            'ids' => [$first->id, $second->id],
            'requirement_id' => $requirement->id,
        ])->assertRedirect();

        $this->assertSame(2, $requirement->testCases()->count());

        $this->actingAs($user)->post(route('test-cases.bulk-assign-tag'), [
            'ids' => [$first->id],
            'tag_id' => $tag->id,
        ])->assertRedirect();

        $this->assertTrue($first->tags()->where('tags.id', $tag->id)->exists());
    }
}
