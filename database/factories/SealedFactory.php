<?php

namespace Database\Factories;

use App\Models\Sealed;
use App\Models\Lot;
use App\Models\SealedBadge;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class SealedFactory extends Factory
{
    protected $model = Sealed::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'code' => $this->generateSealedCode(),
            'statut' => $this->faker->randomElement(['USED', 'NO USED']),
            'lot_id' => Lot::factory(),
            'sealed_badge_id' => SealedBadge::factory(),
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
     * Indicate that the sealed is used.
     */
    public function used()
    {
        return $this->state([
            'statut' => 'USED',
        ]);
    }

    /**
     * Indicate that the sealed is not used.
     */
    public function notUsed()
    {
        return $this->state([
            'statut' => 'NO USED',
        ]);
    }

    /**
     * Set the sealed code.
     *
     * @param string $code
     * @return static
     */
    public function withCode($code)
    {
        return $this->state([
            'code' => $code,
        ]);
    }
}