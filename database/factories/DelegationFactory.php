<?php

namespace Database\Factories;

use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DelegationFactory extends Factory
{
    protected $model = Delegation::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'identifier' => $this->faker->bothify('DLG#####'),
            'delegation_name' => $this->faker->city(),
            'manager_firstname' => $this->faker->firstName(),
            'manager_lastname' => $this->faker->lastName(),
            'manager_phone_2' => $this->faker->phoneNumber(),
            'manager_email' => $this->faker->unique()->safeEmail(),
            'manager_name' => $this->faker->optional()->name(),
            'matricule' => $this->faker->unique()->bothify('MAT#####'),
            'city' => $this->faker->city(),
            'manager_phone' => $this->faker->phoneNumber(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}