<?php

namespace Database\Factories;

use App\Models\TestCase;
use App\Models\TestProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestCase>
 */
class TestCaseFactory extends Factory
{
    protected $model = TestCase::class;

    public function definition(): array
    {
        return [
            'test_project_id' => TestProject::factory(),
            'no' => $this->faker->numberBetween(1, 200),
            'module' => 'Modul '.$this->faker->numberBetween(1, 6),
            'feature_code' => 'F-'.$this->faker->numerify('##'),
            'function_name' => $this->faker->words(3, true),
            'test_id' => 'TC-'.$this->faker->unique()->numerify('####'),
            'reference' => 'U-'.$this->faker->numerify('##'),
            'type' => 'Positif',
            'script_test' => $this->faker->sentence(),
            'procedure_test' => '1. Login. 2. Jalankan skenario.',
            'expected_result' => $this->faker->sentence(),
            'result' => TestCase::RESULT_NOT_RUN,
            'actual_result' => null,
            'tester_name' => null,
            'test_date' => null,
            'evidence' => null,
        ];
    }
}
