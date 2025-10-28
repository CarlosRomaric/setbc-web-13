<?php

namespace Database\Factories;

use App\Models\VerifiedPurchase;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class VerifiedPurchaseFactory extends Factory
{
    protected $model = VerifiedPurchase::class;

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
            'verification_data' => $this->faker->optional()->json,
            'status' => $this->faker->randomElement(['PENDING', 'VERIFIED', 'REJECTED']),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}