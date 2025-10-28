<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\User;
use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class LotFactory extends Factory
{
    protected $model = Lot::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'num' => $this->faker->optional()->numberBetween(1, 1000),
            'number' => $this->faker->optional()->numberBetween(1, 1000),
            'state' => $this->faker->randomElement(['PENDING', 'ACTIVE', 'INACTIVE', 'USED']),
            'user_id' => User::first()->id ?? User::factory()->create()->id,
            'delegation_id' => Delegation::first()->id ?? Delegation::factory()->create()->id,
            'departement_id' => $this->faker->optional()->numberBetween(1, 10000),
            'type' => $this->faker->randomElement(['QR CODE', 'BARCODE']),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}