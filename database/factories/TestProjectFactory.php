<?php

namespace Database\Factories;

use App\Models\TestProject;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TestProject>
 */
class TestProjectFactory extends Factory
{
    protected $model = TestProject::class;

    public function definition(): array
    {
        return [
            'name' => $this->faker->unique()->company().' UAT',
            'application_name' => $this->faker->company().' App',
            'work_order' => 'WO-'.$this->faker->numerify('####'),
            'brd_reference' => 'BRD-'.$this->faker->numerify('###'),
            'environment' => 'QA',
            'description' => $this->faker->sentence(),
        ];
    }
}
