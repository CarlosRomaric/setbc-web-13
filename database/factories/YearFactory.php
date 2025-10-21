<?php

namespace Database\Factories;

use App\Models\Year;
use App\Models\Speculation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class YearFactory extends Factory
{
    protected $model = Year::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $this->faker->randomElement(['CA', 'CF']), // Cacao ou Café
            'name' => $this->faker->word() . ' ' . $this->faker->year(),
            'price' => $this->faker->randomFloat(2, 500, 2000),
            'tare' => $this->faker->numberBetween(50, 150),
            'push_percent' => $this->faker->numberBetween(10, 100),
            'year' => $this->faker->year(),
            'month_start_at' => $this->faker->numberBetween(1, 12),
            'year_start_at' => $this->faker->year(),
            'month_end_at' => $this->faker->numberBetween(1, 12),
            'year_end_at' => $this->faker->year(),
            'yield' => $this->faker->randomFloat(2, 0.5, 3.0),
            'min_weight' => $this->faker->randomFloat(2, 50, 100),
            'max_weight' => $this->faker->randomFloat(2, 100, 500),
            'state' => $this->faker->randomElement([0, 1]), // 0: inactive, 1: active
            'speculation_id' => \App\Models\Speculation::first()->id ?? \App\Models\Speculation::factory()->create()->id,
            'code_ccc' => $this->faker->bothify('CCC-####'),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}