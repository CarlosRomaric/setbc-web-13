<?php

namespace Database\Factories;

use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;

class DelegationFactory extends Factory
{
    use Concerns\GenereUnNumeroIvoirien;

    protected $model = Delegation::class;

    public function definition(): array
    {
        return [
            // identifier sert de clé métier (référencée par departements, agribusinesses…).
            'identifier' => 'DLG' . $this->faker->unique()->numberBetween(10000, 99999),
            'delegation_name' => $this->faker->city(),
            'matricule' => 'MAT' . $this->faker->unique()->numberBetween(10000, 99999),
            'city' => $this->faker->city(),
            'manager_firstname' => $this->faker->firstName(),
            'manager_lastname' => $this->faker->lastName(),
            'manager_phone' => $this->numeroIvoirien(),
            'manager_email' => $this->faker->safeEmail(),
        ];
    }
}
