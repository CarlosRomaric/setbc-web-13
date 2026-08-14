<?php

namespace Database\Factories;

use App\Models\Agribusiness;
use App\Models\Farmer;
use Illuminate\Database\Eloquent\Factories\Factory;

class FarmerFactory extends Factory
{
    use Concerns\GenereUnNumeroIvoirien;

    protected $model = Farmer::class;

    public function definition(): array
    {
        return [
            'identifier' => 'FRM' . strtoupper($this->faker->unique()->bothify('??#####')),
            'lastname' => $this->faker->lastName(),
            'firstname' => $this->faker->firstName(),
            'phone' => $this->numeroIvoirien(),
            'sub_prefecture' => $this->faker->city(),
            'residence' => $this->faker->city(),
            'delegation' => null,
            'departement' => null,
            'agribusiness_id' => null,
            // kyc stocké en varchar : '0','1','2','-1'… NULL/'' = à considérer comme 0.
            'kyc' => '0',
        ];
    }

    /** Producteur avec carte (kyc = 1). */
    public function withCard(): self
    {
        return $this->state(fn () => ['kyc' => '1']);
    }

    /** kyc NULL (doit être traité comme 0 par la logique de comptage). */
    public function kycNull(): self
    {
        return $this->state(fn () => ['kyc' => null]);
    }

    /** Rattache le producteur à une coopérative. */
    public function forAgribusiness(Agribusiness $agribusiness): self
    {
        return $this->state(fn () => ['agribusiness_id' => $agribusiness->id]);
    }
}
