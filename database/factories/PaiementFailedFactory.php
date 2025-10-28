<?php

namespace Database\Factories;

use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PaiementFailedFactory extends Factory
{
    protected $model = PaiementFailed::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'pos_id' => $this->faker->numberBetween(100000, 999999),
            'sender' => $this->faker->phoneNumber(),
            'receiver' => $this->faker->phoneNumber(),
            'amount' => $this->faker->randomFloat(2, 5000, 50000),
            'type' => $this->faker->randomElement(['ONLINE', 'OFFLINE']),
            'reference' => $this->faker->uuid,
            'reason' => $this->faker->sentence(),
            'user_id' => User::factory(),
            'status' => $this->faker->randomElement(['PENDING', 'PAYE', 'FAILED']),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the payment failed is pending.
     */
    public function pending()
    {
        return $this->state([
            'status' => 'PENDING',
        ]);
    }

    /**
     * Indicate that the payment failed was paid.
     */
    public function paid()
    {
        return $this->state([
            'status' => 'PAYE',
        ]);
    }

    /**
     * Indicate that the payment failed status is failed.
     */
    public function failed()
    {
        return $this->state([
            'status' => 'FAILED',
        ]);
    }

    /**
     * Set type to ONLINE.
     */
    public function online()
    {
        return $this->state([
            'type' => 'ONLINE',
        ]);
    }

    /**
     * Set type to OFFLINE.
     */
    public function offline()
    {
        return $this->state([
            'type' => 'OFFLINE',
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

    /**
     * Set the reason.
     *
     * @param string $reason
     * @return static
     */
    public function withReason($reason)
    {
        return $this->state([
            'reason' => $reason,
        ]);
    }
}