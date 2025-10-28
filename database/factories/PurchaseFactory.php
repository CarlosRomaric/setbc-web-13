<?php

namespace Database\Factories;

use App\Models\Purchase;
use App\Models\Farmer;
use App\Models\User;
use App\Models\Year;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PurchaseFactory extends Factory
{
    protected $model = Purchase::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'reference' => $this->generatePurchaseReference(),
            'farmer_id' => Farmer::factory(),
            'user_id' => User::factory(),
            'amount_push' => $this->faker->randomFloat(2, 5000, 50000),
            'latitude' => $this->faker->optional()->latitude,
            'longitude' => $this->faker->optional()->longitude,
            'origin' => $this->faker->randomElement(['ONLINE', 'OFFLINE']),
            'type' => $this->faker->optional()->word,
            'year_id' => Year::factory(),
            'reference_synchro' => $this->faker->optional()->uuid,
            'status' => $this->faker->randomElement(['PAYE', 'IMPAYE']),
            'certifications' => $this->faker->optional()->text(),
            'cash_amount' => $this->faker->randomFloat(2, 0, 40000), // Calculé selon la logique d'origine
            'setbc_reference' => $this->generatePurchaseReference(),
            // 'date_paiement' => $this->faker->optional()->dateTimeThisYear,  // Supprimé car la colonne n'existe pas encore dans la table
            // 'hash' => $this->faker->optional()->sha256,  // Supprimé car la colonne n'existe pas dans la table originale
            // 'total_weight' => $this->faker->randomFloat(2, 10, 1000),  // Supprimé car la colonne n'existe pas dans la table originale
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Generate a random purchase reference in the format P-XXX-XXX
     *
     * @return string
     */
    private function generatePurchaseReference()
    {
        $firstPrefix = rand(100, 999);
        $secondPrefix = rand(100, 999);

        return "P-{$firstPrefix}-{$secondPrefix}";
    }

    /**
     * Indicate that the purchase is paid.
     */
    public function paid()
    {
        return $this->state([
            'status' => 'PAYE',
            'date_paiement' => now(),
        ]);
    }

    /**
     * Indicate that the purchase is unpaid.
     */
    public function unpaid()
    {
        return $this->state([
            'status' => 'IMPAYE',
        ]);
    }

    /**
     * Indicate that the purchase is online.
     */
    public function online()
    {
        return $this->state([
            'origin' => 'ONLINE',
        ]);
    }

    /**
     * Indicate that the purchase is offline.
     */
    public function offline()
    {
        return $this->state([
            'origin' => 'OFFLINE',
        ]);
    }
    
    /**
     * Set the cash amount based on total amount and amount_push
     *
     * @param float $totalAmount
     * @param float $amountPush
     * @return static
     */
    public function withCashAmount($totalAmount, $amountPush)
    {
        return $this->state([
            'cash_amount' => $totalAmount - $amountPush,
        ]);
    }
}