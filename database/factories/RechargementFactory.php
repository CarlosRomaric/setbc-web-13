<?php

namespace Database\Factories;

use App\Models\Rechargement;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class RechargementFactory extends Factory
{
    protected $model = Rechargement::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => $this->faker->unique()->ean13(), // Using EAN13 for string ID
            'reference' => $this->faker->optional()->uuid,
            'user_id' => User::factory(),
            'autor' => $this->faker->name(),
            'date' => $this->faker->date(),
            'title' => $this->faker->sentence(3),
            'amount' => $this->faker->randomFloat(2, 100000, 1000000),
            'supply_amount' => $this->faker->optional()->randomFloat(2, 100000, 1000000),
            'pj' => $this->faker->word(),
            'status' => $this->faker->randomElement(['PENDING', 'APPROVED', 'REJECTED', 'COMPLETED']),
            'type' => $this->faker->randomElement(['BANQUE', 'POS']),
            'visible' => $this->faker->randomElement([0, 1]),
            'locality' => $this->faker->optional()->city(),
            'bank' => $this->faker->optional()->company(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the rechargement is pending.
     */
    public function pending()
    {
        return $this->state([
            'status' => 'PENDING',
        ]);
    }

    /**
     * Indicate that the rechargement is approved.
     */
    public function approved()
    {
        return $this->state([
            'status' => 'APPROVED',
        ]);
    }

    /**
     * Indicate that the rechargement is rejected.
     */
    public function rejected()
    {
        return $this->state([
            'status' => 'REJECTED',
        ]);
    }

    /**
     * Indicate that the rechargement is completed.
     */
    public function completed()
    {
        return $this->state([
            'status' => 'COMPLETED',
        ]);
    }

    /**
     * Set the type to BANQUE.
     */
    public function fromBank()
    {
        return $this->state([
            'type' => 'BANQUE',
        ]);
    }

    /**
     * Set the type to POS.
     */
    public function fromPos()
    {
        return $this->state([
            'type' => 'POS',
        ]);
    }

    /**
     * Set the rechargement as visible.
     */
    public function visible()
    {
        return $this->state([
            'visible' => 1,
        ]);
    }

    /**
     * Set the rechargement as not visible.
     */
    public function notVisible()
    {
        return $this->state([
            'visible' => 0,
        ]);
    }

    /**
     * Set the amount.
     *
     * @param float $amount
     * @return static
     */
    public function withAmount($amount)
    {
        return $this->state([
            'amount' => $amount,
        ]);
    }
}