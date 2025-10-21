<?php

namespace Database\Factories;

use App\Models\Departement;
use Database\Factories\DelegationFactory;
use Database\Factories\RegionFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class DepartementFactory extends Factory
{
    protected $model = Departement::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => $this->faker->numberBetween(1, 100000),
            'name' => $this->faker->city(),
            'delegation_id' => DelegationFactory::new()->create()->id,
            'code_ccc' => $this->faker->optional()->bothify('CCC-####'),
            'region_id' => RegionFactory::new()->create()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}