<?php

namespace App\Models;

use DateTimeInterface;

class Agribusiness extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public static function agribusinessBuyQuery($agribusinessId)
    {
    	$year = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
        $agribusiness = Agribusiness::find($agribusinessId);

        return  $agribusiness->users->reduce(function ($total, $users) use ($year) {
            return $total + $users->purchases()->where('year_id',$year->id)->get()->reduce(function ($total, $purchase) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);
        }, 0);
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    public function getToken()
    {
        $username = config('panelys-push.username');
        $password = config('panelys-push.password');

        $url = config('panelys-push.host')."/api/users/signin";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = <<<DATA
        {
        "username": "$username",
        "password": "$password"
        }
        DATA;

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp)->access_token ?? false;
    }

    public function getSolde($token)
    {
    	$url = config('panelys-push.host')."/api/partner/getVirtualAccountSold";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"posId":'.$this->pos_id.',"username":""}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }

    public function storages()
    {
        return $this->hasMany(Storage::class);
    }

    public function farmers()
    {
        return $this->hasMany(Farmer::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function agribusinessAmount()
    {
    	$token = User::getToken()->access_token;
    }

}
