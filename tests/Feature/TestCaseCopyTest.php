<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseCopyTest extends TestCase
{
    use RefreshDatabase;

    public function test_copy_page_is_prefilled_and_saves_new_test_case(): void
    {
        $user = User::factory()->create();
        $source = TestCaseModel::factory()->create([
            'test_id' => 'F01-01',
            'module' => 'Modul Sumber',
            'function_name' => 'Fungsi Sumber',
            'script_test' => 'Skenario sumber.',
            'result' => TestCaseModel::RESULT_FAILED,
            'actual_result' => 'Gagal pada data uji.',
            'tester_name' => 'Tester Lama',
        ]);

        $response = $this->actingAs($user)->get(route('test-cases.copy', $source));

        $response->assertOk()
            ->assertSee('F01-01-COPY')
            ->assertSee('Skenario sumber.');

        $this->actingAs($user)->post(route('test-cases.store'), [
            'test_project_id' => $source->test_project_id,
            'no' => 99,
            'module' => 'Modul Hasil Copy',
            'function_name' => 'Fungsi Hasil Copy',
            'test_id' => 'F01-01-COPY',
            'type' => 'Positif',
            'script_test' => 'Skenario copy yang sudah diubah.',
            'result' => 'Passed',
            'actual_result' => 'Berhasil setelah diubah.',
            'tester_name' => 'Tester Baru',
            'test_date' => '2026-12-09',
        ])->assertRedirect();

        $copy = TestCaseModel::where('test_id', 'F01-01-COPY')->firstOrFail();

        $this->assertNotSame($source->id, $copy->id);
        $this->assertSame('Skenario copy yang sudah diubah.', $copy->script_test);
        $this->assertSame('Tester Baru', $copy->tester_name);

        $this->assertSame('Skenario sumber.', $source->fresh()->script_test);
        $this->assertSame(TestCaseModel::RESULT_FAILED, $source->fresh()->result);
        $this->assertSame(2, TestCaseModel::count());
    }
}
