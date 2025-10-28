<?php

namespace Database\Factories;

use App\Models\Reclamations; // Using the actual model name from the codebase
use App\Models\User;
use App\Models\Farmer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ReclamationFactory extends Factory
{
    protected $model = Reclamations::class; // Using the actual model name from the codebase

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => User::factory(),
            'farmer_id' => Farmer::factory(),
            'type' => $this->faker->randomElement(['PAYMENT', 'WEIGHT', 'QUALITY', 'FRAUD', 'OTHER']),
            'description' => $this->faker->paragraph(),
            'status' => $this->faker->randomElement(['OPEN', 'IN_PROGRESS', 'RESOLVED', 'CLOSED']),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the reclamation is open.
     */
    public function open()
    {
        return $this->state([
            'status' => 'OPEN',
        ]);
    }

    /**
     * Indicate that the reclamation is in progress.
     */
    public function inProgress()
    {
        return $this->state([
            'status' => 'IN_PROGRESS',
        ]);
    }

    /**
     * Indicate that the reclamation is resolved.
     */
    public function resolved()
    {
        return $this->state([
            'status' => 'RESOLVED',
        ]);
    }

    /**
     * Indicate that the reclamation is closed.
     */
    public function closed()
    {
        return $this->state([
            'status' => 'CLOSED',
        ]);
    }

    /**
     * Set type to PAYMENT.
     */
    public function payment()
    {
        return $this->state([
            'type' => 'PAYMENT',
        ]);
    }

    /**
     * Set type to WEIGHT.
     */
    public function weight()
    {
        return $this->state([
            'type' => 'WEIGHT',
        ]);
    }

    /**
     * Set type to QUALITY.
     */
    public function quality()
    {
        return $this->state([
            'type' => 'QUALITY',
        ]);
    }

    /**
     * Set type to FRAUD.
     */
    public function fraud()
    {
        return $this->state([
            'type' => 'FRAUD',
        ]);
    }

    /**
     * Set type to OTHER.
     */
    public function other()
    {
        return $this->state([
            'type' => 'OTHER',
        ]);
    }
}