<?php

namespace App\Models;

use DateTimeInterface;
use DB;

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
        return DB::select("SELECT COUNT(recharge_requests.id) as data FROM recharge_requests,agribusinesses,users
                    WHERE users.id=recharge_requests.user_id AND agribusinesses.id=users.agribusiness_id AND agribusinesses.id='$id' AND recharge_requests.status=0")[0]->data+0;
    }

    public static function getAlertRechargeBuyer($id)
    {
        return DB::select("SELECT COUNT(recharge_requests.id) as data FROM recharge_requests,agribusinesses,users
                    WHERE users.id=recharge_requests.user_id AND agribusinesses.id=users.agribusiness_id AND agribusinesses.id='$id' AND recharge_requests.status=0")[0]->data+0;
    }

}
