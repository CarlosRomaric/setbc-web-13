<?php

namespace Database\Factories;

use App\Models\Speculation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class SpeculationFactory extends Factory
{
    protected $model = Speculation::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'speculation_name' => $this->faker->randomElement(['Cacao', 'Café']),
            'code_ccc' => $this->faker->bothify('CCC-####'),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}