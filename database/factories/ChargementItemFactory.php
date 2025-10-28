<?php

namespace Database\Factories;

use App\Models\ChargementItem;
use App\Models\Chargement;
use App\Models\PurchaseItem;
use App\Models\Sealed;
use App\Models\Storage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class ChargementItemFactory extends Factory
{
    protected $model = ChargementItem::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'chargement_id' => Chargement::factory(),
            'purchase_item_id' => PurchaseItem::factory(),
            'sealed_id' => Sealed::factory(),
            'storage_id' => Storage::factory(),
            'user_id' => User::factory(),
            'weight' => $this->faker->randomFloat(2, 50, 100),
            'created_at' => now(),
            'updated_at' => now(),
        ];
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
     * Add a quantity of items to the chargement.
     *
     * @param int $quantity
     * @return static
     */
    public function withQuantity($quantity)
    {
        return $this->count($quantity);
    }
}