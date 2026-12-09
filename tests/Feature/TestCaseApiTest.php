<?php

namespace Tests\Feature;

use App\Models\TestCase as TestCaseModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TestCaseApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['uat.api_token' => 'token-uji']);
    }

    public function test_api_requires_a_valid_token(): void
    {
        $this->getJson('/api/test-cases')->assertUnauthorized();
        $this->getJson('/api/test-cases?token=salah')->assertUnauthorized();
    }

    public function test_api_lists_test_cases(): void
    {
        TestCaseModel::factory()->create(['test_id' => 'API-01', 'no' => 1]);
        TestCaseModel::factory()->create(['test_id' => 'API-02', 'no' => 2]);

        $response = $this->getJson('/api/test-cases', ['X-Api-Token' => 'token-uji']);

        $response->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonCount(2, 'data');

        $this->assertSame('API-01', $response->json('data.0.test_id'));
    }

    public function test_api_shows_a_single_test_case_with_details(): void
    {
        $case = TestCaseModel::factory()->create(['test_id' => 'API-SINGLE']);
        $case->steps()->create(['position' => 1, 'step' => 'Login']);

        $this->getJson('/api/test-cases/'.$case->id, ['X-Api-Token' => 'token-uji'])
            ->assertOk()
            ->assertJsonPath('data.test_id', 'API-SINGLE')
            ->assertJsonCount(1, 'data.steps');
    }

    public function test_api_creates_a_test_case(): void
    {
        $response = $this->postJson('/api/test-cases', [
            'module' => 'Modul API',
            'test_id' => 'API-BARU',
            'type' => 'Positif',
            'script_test' => 'Skenario uji',
            'result' => 'Belum Diuji',
        ], ['X-Api-Token' => 'token-uji']);

        $response->assertCreated()->assertJsonPath('data.test_id', 'API-BARU');

        $this->assertDatabaseHas('test_cases', ['test_id' => 'API-BARU']);
    }

    public function test_api_updates_the_result_and_records_a_run(): void
    {
        $case = TestCaseModel::factory()->create([
            'test_id' => 'API-UPDATE',
            'result' => TestCaseModel::RESULT_NOT_RUN,
        ]);

        $this->patchJson('/api/test-cases/'.$case->id, [
            'result' => TestCaseModel::RESULT_PASSED,
            'test_date' => '2026-12-09',
        ], ['X-Api-Token' => 'token-uji'])
            ->assertOk()
            ->assertJsonPath('data.result', TestCaseModel::RESULT_PASSED);

        $this->assertSame(1, $case->runs()->count());
    }

    public function test_api_rejects_an_invalid_result(): void
    {
        $case = TestCaseModel::factory()->create();

        $this->patchJson('/api/test-cases/'.$case->id, [
            'result' => 'Ngawur',
        ], ['X-Api-Token' => 'token-uji'])->assertStatus(422);
    }
}
