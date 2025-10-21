<?php

namespace Database\Factories;

use App\Models\VerifiedPurchaseItem;
use App\Models\VerifiedPurchase;
use App\Models\PurchaseItem;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

class VerifiedPurchaseItemFactory extends Factory
{
    protected $model = VerifiedPurchaseItem::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'id' => (string) Str::uuid(),
            'verified_purchase_id' => VerifiedPurchase::factory(),
            'purchase_item_id' => PurchaseItem::factory(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}