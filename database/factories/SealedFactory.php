<?php

namespace Database\Factories;

use App\Models\Sealed;
use Illuminate\Database\Eloquent\Factories\Factory;

class SealedFactory extends Factory
{
    protected $model = Sealed::class;

    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numberBetween(1, 1_000_000),
            // statut : 'USED' (bit 1 dans l'encodage) sinon non utilisé.
            'statut' => 'USED',
            'lot_id' => null,
        ];
    }

    /** Scellé utilisé (bit = 1 dans le bitmask 64 bits). */
    public function used(): self
    {
        return $this->state(fn () => ['statut' => 'USED']);
    }

    /** Scellé non utilisé (bit = 0). */
    public function unused(): self
    {
        return $this->state(fn () => ['statut' => 'NO USED']);
    }
}
