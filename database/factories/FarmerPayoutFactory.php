<?php

namespace Database\Factories;

use App\Models\FarmerPayout;
use Illuminate\Database\Eloquent\Factories\Factory;

class FarmerPayoutFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var string
     */
    protected $model = FarmerPayout::class;

    /**
     * Define the model's default state.
     *
     * @return array
     */
    public function definition()
    {
        return [
            'partner_reference' => FarmerPayout::generatePartnerReference(),
            'matricule' => 'MAT-'.$this->faker->unique()->numerify('######'),
            'sender_number' => '2250505050505',
            'pos_id' => 12,
            'deposit_amount' => 10000,
            'payout_amount' => 5000,
            'receiver_prefix' => '225',
            'receiver_reference' => '0701020304',
            'gateway' => FarmerPayout::GATEWAY_MOBILE_MONEY,
            'state' => FarmerPayout::STATE_DRAFT,
            'attempts' => 0,
        ];
    }
}
