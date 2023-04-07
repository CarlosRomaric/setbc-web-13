<?php

namespace App\Models;

use DateTimeInterface;
use Models\Delegation;
use Log;

class AgribusinessSign extends Model
{
    //protected $table =  'agribusinesses_sign';
    
    protected $dates = [
        'created_at',
        'updated_at'
    ];

    

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public static function post($token,$agribusiness_sign)
    {
    	 
    	$url = "https://partnerapi.panelys.com/api/initCoopCreation";
    	$path = url('/storage').'/';

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);
        $headers = array(
        	"Authorization: Bearer $token",
        	"Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"name": "'.$agribusiness_sign->name.'",
                    "contactLastname": "'.$agribusiness_sign->managerfistname.'",
                    "contactFirstname": "'.$agribusiness_sign->managerlastname.'",
                    "contact": "'.$agribusiness_sign->phone.'",
                    "address": "'.$agribusiness_sign->address.'",
                    "area": "'.$agribusiness_sign->area.'",
                    "city": "'.$agribusiness_sign->city.'",
                    "postalCode": "00225",
                    "email": "'.$agribusiness_sign->email.'",
                    "photoCommercialRegister": "'.$path.$agribusiness_sign->photo_commercial_register.'",
                    "photoDFE": "'.$path.$agribusiness_sign->photo_dfe.'",
                    "photoPieceIdentite": "'.$path.$agribusiness_sign->name.'",
                    "photoProfil": "'.$path.$agribusiness_sign->picture_front_identity_document_manager.'",
                    "fullName": "'.$agribusiness_sign->managerfistname.' '.$agribusiness_sign->managerlastname.'",
                    "lastname": "'.$agribusiness_sign->deleguelastname.'",
                    "firstname": "'.$agribusiness_sign->deleguefirstname.'",
                    "contactDelegue": "'.$agribusiness_sign->deleguecontact.'",
                    "emailDelegue": "'.$agribusiness_sign->delegueemail.'",
                    "cityDelegue": "'.$agribusiness_sign->deleguecity.'",
                    "delegueBirthdate": "'.$agribusiness_sign->deleguebirthdate.'",
                    "delegueBirthplace" : "'.$agribusiness_sign->deleguebirthplace.'"}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        Log::info("response from partnerapi");
        Log::info($resp);
        curl_close($curl);
    
    	//dd($resp);
    
        return json_decode($resp);
    }


}
