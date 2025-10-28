<?php

namespace Database\Factories;

use App\Models\Storage;
use App\Models\Agribusiness;
use App\Models\Buyer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class StorageFactory extends Factory
{
    protected $model = Storage::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'agribusiness_id' => Agribusiness::factory(),
            'buyer_id' => Buyer::factory(),
            'name' => $this->faker->word(),
            'description' => $this->faker->optional()->sentence(),
            'town' => $this->faker->city(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}