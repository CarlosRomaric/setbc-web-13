<?php

namespace Database\Factories;

use App\Models\Speculation;
use App\Models\Year;
use Illuminate\Database\Eloquent\Factories\Factory;

class YearFactory extends Factory
{
    protected $model = Year::class;

    public function definition(): array
    {
        return [
            'type' => 'Campagne principale',
            'name' => 'Campagne principale ' . $this->faker->numberBetween(2023, 2026),
            'price' => 1000,
            'tare' => 1,
            'push_percent' => 0,
            'year' => '2025-10-01',
            'month_start_at' => '10',
            'year_start_at' => '2025',
            'month_end_at' => '9',
            'year_end_at' => '2026',
            'yield' => 1,
            'min_weight' => 0,
            'max_weight' => 100,
            // state = 1 => campagne EN COURS (active) ; autre valeur => campagne passée.
            'state' => 1,
            'speculation_id' => Speculation::factory(),
            'code_ccc' => null,
            'tolerance_min_chargement' => 0,
            'tolerance_max_chargement' => 0,
            'pending_payments_limit' => null,
        ];
    }

    /** Campagne en cours (state = 1). */
    public function current(): self
    {
        return $this->state(fn () => ['state' => 1]);
    }

    /** Campagne passée / inactive (state != 1). */
    public function past(): self
    {
        return $this->state(fn () => ['state' => 2]);
    }

    /** Rattache la campagne à une spéculation existante. */
    public function forSpeculation(Speculation $speculation): self
    {
        return $this->state(fn () => ['speculation_id' => $speculation->id]);
    }
}
