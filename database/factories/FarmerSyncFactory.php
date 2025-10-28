<?php

namespace Database\Factories;

use App\Models\FarmerSync;
use App\Models\User;
use App\Models\Farmer;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class FarmerSyncFactory extends Factory
{
    protected $model = FarmerSync::class;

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
            'action' => $this->faker->randomElement(['created', 'updated']),
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the sync action was creation.
     */
    public function created()
    {
        return $this->state([
            'action' => 'created',
        ]);
    }

    /**
     * Indicate that the sync action was update.
     */
    public function updated()
    {
        return $this->state([
            'action' => 'updated',
        ]);
    }

    /**
     * Set the synced_at timestamp.
     *
     * @param \DateTime|string $timestamp
     * @return static
     */
    public function syncedAt($timestamp)
    {
        return $this->state([
            'synced_at' => $timestamp,
        ]);
    }

    /**
     * Set the action.
     *
     * @param string $action
     * @return static
     */
    public function withAction($action)
    {
        return $this->state([
            'action' => $action,
        ]);
    }
}