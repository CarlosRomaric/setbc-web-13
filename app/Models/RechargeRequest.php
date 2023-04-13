<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Support\Facades\DB;

class RechargeRequest extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

	public function user() {
    	return $this->belongsTo(User::class);
    }

    public static function getAlertRechargeAgribusiness($id)
    {
        return DB::table('users')
        ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
        ->join('recharge_requests', 'users.id', '=', 'recharge_requests.user_id')
        ->where('agribusinesses.id', $id)
        ->count();
    }

    public static function getAlertRechargeBuyer($id)
    {
        return DB::table('users')
        ->join('buyers', 'buyers.id', '=', 'users.buyer_id')
        ->join('recharge_requests', 'users.id', '=', 'recharge_requests.user_id')
        ->where('buyers.id', $id)
        ->count();
    }

}
