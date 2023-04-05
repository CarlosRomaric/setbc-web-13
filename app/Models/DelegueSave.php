<?php

namespace App\Models;

use DateTimeInterface;

class DelegueSave extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public static function post($token,$delegue_save,$pos_id)
    {
    	 
    	$url = "https://partnerapi.panelys.com/api/initDelgCreation";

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
        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);
    
        return json_decode($resp);
    }
}