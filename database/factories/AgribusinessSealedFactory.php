<?php

namespace Database\Factories;

use App\Models\AgribusinessSealed;
use App\Models\Agribusiness;
use App\Models\Sealed;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AgribusinessSealedFactory extends Factory
{
    protected $model = AgribusinessSealed::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'agribusiness_id' => Agribusiness::factory(),
            'sealed_id' => Sealed::factory(),
            'assigned_by' => User::factory(),
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Set the assigned_by user.
     *
     * @param string $userId
     * @return static
     */
    public function assignedBy($userId)
    {
        return $this->state([
            'assigned_by' => $userId,
        ]);
    }

    /**
     * Set the assigned_at timestamp.
     *
     * @param string $timestamp
     * @return static
     */
    public function assignedAt($timestamp)
    {
        return $this->state([
            'assigned_at' => $timestamp,
        ]);
    }
}