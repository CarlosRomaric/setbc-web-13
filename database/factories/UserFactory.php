<?php

namespace Database\Factories;

use App\Models\Agribusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

class UserFactory extends Factory
{
    use Concerns\GenereUnNumeroIvoirien;

    protected $model = User::class;

    public function definition(): array
    {
        return [
            'reference' => 'USR' . strtoupper($this->faker->unique()->bothify('??####')),
            'lastname' => $this->faker->lastName(),
            'firstname' => $this->faker->firstName(),
            'username' => $this->faker->unique()->userName(),
            'phone' => $this->numeroIvoirien(),
            'email' => $this->faker->unique()->safeEmail(),
            'password' => Hash::make('password'),
            // type = rôle métier de scoping (COOPERATIVE, DELEGATION, PANELYS…).
            'type' => 'COOPERATIVE',
            'agribusiness_id' => null,
            'departement' => null,
            'delegation_id' => null,
            'is_active' => 1,
        ];
    }

    /** Utilisateur coopérative rattaché à une agribusiness. */
    public function coop(Agribusiness $agribusiness): self
    {
        return $this->state(fn () => [
            'type' => 'COOPERATIVE',
            'agribusiness_id' => $agribusiness->id,
        ]);
    }

    /** Utilisateur délégation (périmètre = sa délégation). */
    public function delegation(?string $delegationIdentifier = null): self
    {
        return $this->state(fn () => [
            'type' => 'DELEGATION',
            'delegation_id' => $delegationIdentifier,
        ]);
    }

    /** Utilisateur Panelys (périmètre global). */
    public function panelys(): self
    {
        return $this->state(fn () => ['type' => 'PANELYS']);
    }
}
