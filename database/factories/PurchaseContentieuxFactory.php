<?php

namespace Database\Factories;

use App\Models\PurchaseContentious;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PurchaseContentieuxFactory extends Factory
{
    protected $model = PurchaseContentious::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'code' => $this->faker->bothify('???#####'),
            'comment' => $this->faker->sentence(),
            'user_id' => User::factory(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}