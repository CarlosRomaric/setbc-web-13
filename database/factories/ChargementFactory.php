<?php

namespace Database\Factories;

use App\Models\Chargement;
use App\Models\Agribusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ChargementFactory extends Factory
{
    protected $model = Chargement::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'reference' => $this->generateChargementReference(),
            'user_id' => User::factory(),
            'speculation_id' => \App\Models\Speculation::first()->id ?? \App\Models\Speculation::factory()->create()->id,
            'year_id' => \App\Models\Year::first()->id ?? \App\Models\Year::factory()->create()->id,
            'quantity' => $this->faker->randomFloat(2, 1000, 10000),
            'load_quantity' => $this->faker->randomFloat(2, 500, 5000),
            'date' => $this->faker->date(),
            'status' => $this->faker->randomElement(['En attente', 'Annulé', 'En pause', 'Terminé']),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Generate a random chargement reference
     *
     * @return string
     */
    private function generateChargementReference()
    {
        $firstPrefix = rand(100, 999);
        $secondPrefix = rand(100, 999);

        return "CHG-{$firstPrefix}-{$secondPrefix}";
    }

    /**
     * Indicate that the chargement is started.
     */
    public function started()
    {
        return $this->state([
            'status' => 'Démarré',
        ]);
    }

    /**
     * Indicate that the chargement is in progress.
     */
    public function inProgress()
    {
        return $this->state([
            'status' => 'En cours',
        ]);
    }

    /**
     * Indicate that the chargement is completed.
     */
    public function completed()
    {
        return $this->state([
            'status' => 'Terminé',
        ]);
    }

    /**
     * Indicate that the chargement is cancelled.
     */
    public function cancelled()
    {
        return $this->state([
            'status' => 'Annulé',
        ]);
    }
}