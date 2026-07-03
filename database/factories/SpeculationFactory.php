<?php

namespace Database\Factories;

use App\Models\Speculation;
use Illuminate\Database\Eloquent\Factories\Factory;

class SpeculationFactory extends Factory
{
    protected $model = Speculation::class;

    public function definition(): array
    {
        return [
            'speculation_name' => 'Cacao',
            'code_ccc' => '',
        ];
    }

    /** Spéculation Cacao. */
    public function cacao(): self
    {
        return $this->state(fn () => ['speculation_name' => 'Cacao']);
    }

    /** Spéculation Café. */
    public function cafe(): self
    {
        return $this->state(fn () => ['speculation_name' => 'Café']);
    }
}
