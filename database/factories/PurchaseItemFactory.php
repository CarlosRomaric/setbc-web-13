<?php

namespace Database\Factories;

use App\Models\PurchaseItem;
use App\Models\Purchase;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class PurchaseItemFactory extends Factory
{
    protected $model = PurchaseItem::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'purchase_id' => Purchase::factory(),
            'code' => $this->generateSealedCode(),
            'weight' => $this->faker->randomFloat(2, 50, 100),
            'amount' => $this->faker->randomFloat(2, 25000, 100000),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Generate a random sealed code in various formats
     *
     * @return string
     */
    private function generateSealedCode()
    {
        // Randomly choose between numeric and alphanumeric formats
        if ($this->faker->boolean) {
            // Numeric format: 12 digits - using randomDigitNotNull for first digit and randomDigit for others
            $code = $this->faker->randomDigitNotNull();
            for ($i = 1; $i < 12; $i++) {
                $code .= $this->faker->randomDigit();
            }
            return $code;
        } else {
            // Alphanumeric format: SCELL + 3 digits
            return 'SCELL' . str_pad($this->faker->randomNumber(3), 3, '0', STR_PAD_LEFT);
        }
    }

    /**
     * Set the weight explicitly.
     *
     * @param float $weight
     * @return static
     */
    public function withWeight($weight)
    {
        return $this->state([
            'weight' => $weight,
        ]);
    }

    /**
     * Set the amount explicitly.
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