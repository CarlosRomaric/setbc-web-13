<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Hash;

class UserFactory extends Factory
{
    protected $model = User::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        $types = ['ADMIN', 'DELEGATION', 'DELEGUE', 'COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'CONSEIL', 'AUTRES'];
        
        return [
            'id' => (string) Str::uuid(),
            'reference' => 'USR' . strtoupper(Str::random(8)),
            'lastname' => $this->faker->lastName(),
            'firstname' => $this->faker->firstName(),
            'username' => $this->faker->userName(),
            'username_panelys' => $this->faker->phoneNumber(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => $this->faker->phoneNumber(),
            'other_phone' => $this->faker->optional()->phoneNumber(),
            'type' => $this->faker->randomElement($types),
            'password' => Hash::make('password123'),
            'is_active' => 1,
            'last_password_change_date' => now(),
            'email_verified_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     *
     * @return \Illuminate\Database\Eloquent\Factories\Factory
     */
    public function unverified()
    {
        return $this->state(function (array $attributes) {
            return [
                'email_verified_at' => null,
            ];
        });
    }
    
    /**
     * Indicate that the user is an admin.
     */
    public function admin()
    {
        return $this->state([
            'type' => 'ADMIN',
        ]);
    }
    
    /**
     * Indicate that the user is a delegation.
     */
    public function delegation()
    {
        return $this->state([
            'type' => 'DELEGATION',
        ]);
    }
    
    /**
     * Indicate that the user is a delegue.
     */
    public function delegue()
    {
        return $this->state([
            'type' => 'DELEGUE',
        ]);
    }
    
    /**
     * Indicate that the user is a cooperative.
     */
    public function cooperative()
    {
        return $this->state([
            'type' => 'COOPERATIVE',
        ]);
    }
}