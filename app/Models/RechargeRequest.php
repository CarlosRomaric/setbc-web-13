<?php

namespace App\Models;

use Illuminate\Support\Facades\DB;

class RechargeRequest extends Model
{

	public function user() {
    	return $this->belongsTo(User::class);
    }

    public static function getAlertRechargeAgribusiness($id)
    {
        return DB::table('users')
            ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('recharge_requests', 'users.id', '=', 'recharge_requests.user_id')
            ->where('agribusinesses.id', $id)
            ->where('recharge_requests.status',0)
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
