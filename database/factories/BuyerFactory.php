<?php

namespace Database\Factories;

use App\Models\Buyer;
use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class BuyerFactory extends Factory
{
    protected $model = Buyer::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $this->faker->randomElement(['DOMESTIC', 'EXPORT', 'INDUSTRIAL']),
            'name' => $this->faker->optional()->company(),
            'commercial_register' => $this->faker->optional()->word(),
            'address' => $this->faker->optional()->address(),
            'email' => $this->faker->optional()->safeEmail(),
            'created_year' => $this->faker->optional()->year(),
            'firstname' => $this->faker->firstName(),
            'lastname' => $this->faker->lastName(),
            'phone' => $this->faker->unique()->phoneNumber(),
            'departement' => $this->faker->city(),
            'delegation_id' => Delegation::factory(),
            'status' => $this->faker->randomElement([0, 1]),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the buyer is active.
     */
    public function active()
    {
        return $this->state([
            'status' => 1,
        ]);
    }

    /**
     * Indicate that the buyer is inactive.
     */
    public function inactive()
    {
        return $this->state([
            'status' => 0,
        ]);
    }

    /**
     * Set the buyer type to DOMESTIC.
     */
    public function domestic()
    {
        return $this->state([
            'type' => 'DOMESTIC',
        ]);
    }

    /**
     * Set the buyer type to EXPORT.
     */
    public function export()
    {
        return $this->state([
            'type' => 'EXPORT',
        ]);
    }

    /**
     * Set the buyer type to INDUSTRIAL.
     */
    public function industrial()
    {
        return $this->state([
            'type' => 'INDUSTRIAL',
        ]);
    }
}