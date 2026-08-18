<?php

namespace Database\Factories;

use App\Models\Agribusiness;
use App\Models\Storage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * ============================================================================
 *  UN MAGASIN
 * ============================================================================
 *
 * Un magasin appartient soit à une coopérative (agribusiness_id), soit à un
 * acheteur (buyer_id) ; les deux colonnes sont nullables et l'application ne
 * remplit jamais les deux à la fois. Par défaut on ne rattache rien : c'est au
 * test de dire à qui le magasin appartient, pour que le lien soit explicite
 * dans le décor plutôt que caché dans la factory.
 */
class StorageFactory extends Factory
{
    protected $model = Storage::class;

    public function definition(): array
    {
        return [
            'name' => 'Magasin ' . strtoupper($this->faker->unique()->bothify('??##')),
            'town' => $this->faker->city(),
            'description' => null,
            'agribusiness_id' => null,
            'buyer_id' => null,
        ];
    }

    /** Rattache le magasin à une coopérative. */
    public function forAgribusiness(Agribusiness $agribusiness): self
    {
        return $this->state(fn () => ['agribusiness_id' => $agribusiness->id]);
    }
}
