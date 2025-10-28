<?php

namespace Database\Factories;

use App\Models\AgribusinessSign;
use Database\Factories\AgribusinessFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class AgribusinessSignFactory extends Factory
{
    protected $model = AgribusinessSign::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'agribusiness_id' => AgribusinessFactory::new()->create()->id,
            'delegue_id' => UserFactory::new()->create()->id,
            'firstname' => $this->faker->firstName(),
            'lastname' => $this->faker->lastName(),
            'phone' => $this->faker->unique()->phoneNumber(),
            'phone_pca' => $this->faker->unique()->phoneNumber(),
            'email' => $this->faker->unique()->safeEmail(),
            'role' => 'PCA',
            'managerfirstname' => $this->faker->firstName(),
            'managerlastname' => $this->faker->lastName(),
            'managerfistname' => $this->faker->firstName(), // Maintaining the typo from the actual codebase
            'name' => $this->faker->company(),
            'sigle' => $this->faker->lexify('???'),
            'address' => $this->faker->address(),
            'created_year' => $this->faker->year(),
            'matricule' => 'AGR' . strtoupper(Str::random(6)),
            'delegation_id' => $this->faker->word(),
            'departement' => $this->faker->city(),
            'city' => $this->faker->city(),
            'pos_id' => $this->faker->numberBetween(100000, 999999),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Indicate that the sign is for a PCA.
     */
    public function pca()
    {
        return $this->state([
            'role' => 'PCA',
        ]);
    }

    /**
     * Indicate that the sign is for an administrator.
     */
    public function admin()
    {
        return $this->state([
            'role' => 'ADMIN',
        ]);
    }

    /**
     * Set phone and phone_pca to the same value.
     */
    public function samePhoneNumbers()
    {
        $phone = $this->faker->phoneNumber();
        return $this->state([
            'phone' => $phone,
            'phone_pca' => $phone,
        ]);
    }
}