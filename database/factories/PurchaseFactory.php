<?php

namespace Database\Factories;

use App\Models\Farmer;
use App\Models\Purchase;
use App\Models\User;
use App\Models\Year;
use Illuminate\Database\Eloquent\Factories\Factory;

class PurchaseFactory extends Factory
{
    protected $model = Purchase::class;

    public function definition(): array
    {
        return [
            'reference' => 'ACH' . strtoupper($this->faker->unique()->bothify('??#####')),
            'farmer_id' => Farmer::factory(),
            'user_id' => User::factory(),
            'year_id' => Year::factory(),
            'type' => 'Cacao',
            'status' => 1,
            'total_weight' => $this->faker->numberBetween(10, 500),
            'cash_amount' => $this->faker->numberBetween(1000, 100000),
        ];
    }

    /** Achat rattaché à une campagne donnée. */
    public function forYear(Year $year): self
    {
        return $this->state(fn () => ['year_id' => $year->id]);
    }

    /** Achat effectué par un utilisateur (coopérative) donné. */
    public function byUser(User $user): self
    {
        return $this->state(fn () => ['user_id' => $user->id]);
    }

    /** Achat d'un producteur donné. */
    public function forFarmer(Farmer $farmer): self
    {
        return $this->state(fn () => ['farmer_id' => $farmer->id]);
    }
}
