<?php

namespace Database\Factories;

use App\Models\Farmer;
use Illuminate\Database\Eloquent\Factories\Factory;

class FarmerFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = Farmer::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'identifier' => 'MAT-'.$this->faker->unique()->numerify('######'),
            'lastname' => $this->faker->lastName(),
            'firstname' => $this->faker->firstName(),
            'phone' => '07'.$this->faker->unique()->numerify('########'),
        ];
    }
}
