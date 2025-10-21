<?php

namespace Database\Factories;

use App\Models\PurchaseSms;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PurchaseSmsFactory extends Factory
{
    protected $model = PurchaseSms::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'reference' => $this->faker->uuid,
            'purchase_id' => Purchase::factory(),
            'reference_panelys' => $this->faker->optional()->uuid,
            'status' => $this->faker->randomElement(['PAYE', 'IMPAYE']),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}