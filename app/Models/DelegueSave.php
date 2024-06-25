<?php

namespace App\Models;
use Log;
use App\Http\Clients\PushClient;

class DelegueSave extends Model
{

    public static function post($token, $delegue_save, $pos_id)
    {
    	$url = config('panelys-push.host')."/api/initDelgCreation";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $headers = array(
        	"Authorization: Bearer $token",
        	"Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{
            "lastname": "'.$delegue_save->lastname.'",
            "firstname": "'.$delegue_save->firstname.'",
            "username": "'.$delegue_save->username.'",
            "contact": "'.$delegue_save->phone.'",
            "address": "'.$delegue_save->address.'",
            "birthdate": "'.$delegue_save->birthdate.'",
            "birthplace": "'.$delegue_save->birthplace.'",
            "city": "'.$delegue_save->city.'",
            "email": "'.$delegue_save->email.'",
            "posId": "'.$pos_id.'"
        }';
        Log::info($data);
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);
        $resp = curl_exec($curl);
        Log::info(json_encode($resp));
        curl_close($curl);

        return json_decode($resp);
    }

    public static function retry($data)
    {
        $push_client = new PushClient();
        $result = $push_client->delegueSave($data);
        return $result;
    }


    public function agribusienss()
    {
        return $this->belongsTo(Agribusiness::class);
    }

}
