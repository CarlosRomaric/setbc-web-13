<?php

namespace Database\Factories;

use App\Models\Agribusiness;
use App\Models\Delegation;
use Illuminate\Database\Eloquent\Factories\Factory;

class AgribusinessFactory extends Factory
{
    use Concerns\GenereUnNumeroIvoirien;

    protected $model = Agribusiness::class;

    public function definition(): array
    {
        return [
            'reference' => 'AGB' . strtoupper($this->faker->unique()->bothify('??###')),
            'sigle' => strtoupper($this->faker->lexify('???')),
            'name' => $this->faker->company(),
            'email' => $this->faker->safeEmail(),
            'city' => $this->faker->city(),
            'phone' => $this->numeroIvoirien(),
            'delegation_id' => null,
            'departement' => $this->faker->city(),
            'status' => 1,
        ];
    }

    /** Rattache la coopérative à une délégation (FK delegation_id => delegations.id / UUID). */
    public function forDelegation(Delegation $delegation): self
    {
        return $this->state(fn () => [
            'delegation_id' => $delegation->id,
        ]);
    }
}
