<?php

namespace Database\Factories;

use App\Models\Agribusiness;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AgribusinessFactory extends Factory
{
    protected $model = Agribusiness::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'name' => $this->faker->company(),
            'reference' => 'AGB' . strtoupper(Str::random(6)),
            'sigle' => $this->faker->lexify('???'),
            'address' => $this->faker->address(),
            'email' => $this->faker->unique()->safeEmail(),
            'created_year' => $this->faker->year(),
            'sms_amount' => $this->faker->numberBetween(0, 1000),
            'delegation_id' => null, // Will be set by relationship
            'departement' => $this->faker->city(),
            'city' => $this->faker->city(),
            'phone' => $this->faker->phoneNumber(),
            'manager' => $this->faker->name(),
            'pos_id' => $this->faker->numberBetween(100000, 999999),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}