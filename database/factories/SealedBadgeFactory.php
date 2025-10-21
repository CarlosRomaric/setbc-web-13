<?php

namespace Database\Factories;

use App\Models\SealedBadge;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class SealedBadgeFactory extends Factory
{
    protected $model = SealedBadge::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => $this->faker->ean13(), // Use string ID as per migration
            'user_id' => User::first()->id ?? User::factory()->create()->id,
            'status' => $this->faker->boolean,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}