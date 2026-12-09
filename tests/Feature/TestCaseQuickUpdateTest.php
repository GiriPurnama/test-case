<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\TestCaseAudit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseQuickUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_detail_page_shows_inline_result_and_date_form(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $response = $this->actingAs($user)->get(route('test-cases.show', $case));

        $response->assertOk();
        $response->assertSee(route('test-cases.quick-update', $case), false);
        $response->assertSee('name="result"', false);
        $response->assertSee('name="test_date"', false);
        $response->assertSee('name="actual_result"', false);
    }

    public function test_detail_page_uses_main_column_and_scrollable_side_panel(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create();

        $response = $this->actingAs($user)->get(route('test-cases.show', $case));

        $response->assertOk();
        $response->assertSee('class="detail-layout"', false);
        $response->assertSee('class="detail-main"', false);
        $response->assertSee('class="detail-side"', false);
        $response->assertSee('class="card side-panel"', false);
        $response->assertSee('Hasil Eksekusi');
        $response->assertSee('Penugasan Tester');
        $response->assertSee('Tag, Requirement');
        $response->assertSee('Riwayat Eksekusi');
        $response->assertSee('Temuan');
    }

    public function test_quick_update_changes_result_and_test_date(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)
            ->patch(route('test-cases.quick-update', $case), [
                'result' => TestCaseModel::RESULT_PASSED,
                'test_date' => '2026-12-09',
                'actual_result' => 'Login berhasil, dashboard tampil normal.',
            ])
            ->assertRedirect(route('test-cases.show', $case))
            ->assertSessionHas('status');

        $case->refresh();

        $this->assertSame(TestCaseModel::RESULT_PASSED, $case->result);
        $this->assertSame('2026-12-09', $case->test_date->toDateString());
        $this->assertSame('Login berhasil, dashboard tampil normal.', $case->actual_result);
    }

    public function test_quick_update_saves_the_note_without_touching_other_fields(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
            'actual_result' => null,
        ]);

        $this->actingAs($user)
            ->patch(route('test-cases.quick-update', $case), [
                'result' => TestCaseModel::RESULT_PASSED,
                'test_date' => '2026-12-09',
                'actual_result' => 'Catatan hasil uji.',
            ])
            ->assertRedirect(route('test-cases.show', $case));

        $case->refresh();

        $this->assertSame('Catatan hasil uji.', $case->actual_result);
        $this->assertSame(TestCaseModel::RESULT_PASSED, $case->result);
        $this->assertSame('2026-12-09', $case->test_date->toDateString());
    }

    public function test_quick_update_can_clear_the_note(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
            'actual_result' => 'Catatan lama.',
        ]);

        $this->actingAs($user)
            ->patch(route('test-cases.quick-update', $case), [
                'result' => TestCaseModel::RESULT_PASSED,
                'test_date' => '2026-12-09',
                'actual_result' => '',
            ])
            ->assertRedirect(route('test-cases.show', $case));

        $this->assertNull($case->fresh()->actual_result);
    }

    public function test_quick_update_can_clear_the_test_date(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_FAILED,
            'test_date' => '2026-12-01',
        ]);

        $this->actingAs($user)
            ->patch(route('test-cases.quick-update', $case), [
                'result' => TestCaseModel::RESULT_FAILED,
                'test_date' => '',
            ])
            ->assertRedirect(route('test-cases.show', $case));

        $this->assertNull($case->fresh()->test_date);
    }

    public function test_quick_update_writes_an_audit_trail(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_NOT_RUN,
            'test_date' => null,
        ]);

        $this->actingAs($user)->patch(route('test-cases.quick-update', $case), [
            'result' => TestCaseModel::RESULT_BLOCKED,
            'test_date' => '2026-12-09',
            'actual_result' => 'Menunggu Environment',
        ]);

        $audit = TestCaseAudit::where('test_case_id', $case->id)->latest('id')->firstOrFail();

        $this->assertSame(TestCaseAudit::ACTION_UPDATED, $audit->action);
        $this->assertArrayHasKey('result', $audit->changes);
        $this->assertArrayHasKey('test_date', $audit->changes);
        $this->assertArrayHasKey('actual_result', $audit->changes);
    }

    public function test_quick_update_rejects_an_unknown_result(): void
    {
        $user = User::factory()->create();
        $case = TestCaseModel::factory()->create([
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ]);

        $this->actingAs($user)
            ->patch(route('test-cases.quick-update', $case), ['result' => 'Ngawur'])
            ->assertSessionHasErrors('result');

        $this->assertSame(TestCaseModel::RESULT_NOT_RUN, $case->fresh()->result);
    }
}
