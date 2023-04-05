<?php

namespace App\Models;

use DateTimeInterface;
use DB;

class Agribusiness extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];


	public $HOST = 'https://partnerapi.panelys.com';
    public $username = 'gelico@panelyscash.com';
    public $password = 'Pcw4SSY2EuZpzg+cc6SYW';

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public static function agribusinessBuyQuery($agribusinessId)
    {
    	
    	if(is_null(session()->get('year_id'))){
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.state=1 AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = '$agribusinessId' ")[0]->total_weight+0;
        }else{
	        return DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,years WHERE  purchases.year_id= years.id AND years.id='".session()->get('year_id')."' AND purchase_items.purchase_id=purchases.id 
                            AND users.id=purchases.user_id AND users.agribusiness_id = '$agribusinessId' ")[0]->total_weight+0;
        }
    }
    
    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

	
    public function getToken()
    {
    	
        $username = $this->username;
        $password = $this->password;
    
        $url = $this->HOST."/api/users/signin";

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
    	 
    	$url = $this->HOST."/api/partner/getVirtualAccountSold";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    
    	//var_dump($this->pos_id);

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
    
    public function Farmers()
    {
        return $this->hasMany(Farmer::class);
    }
    
    public function Users()
    {
        return $this->hasMany(User::class);
    }


    public function AgribusinessAmount()
    {
    	$token = User::getToken()->access_token;
    }

}
