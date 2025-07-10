<?php

namespace App\Models;
use Log;
use App\Http\Clients\PushClient;

class AgribusinessSign extends Model
{

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime', // optional but common
    ];

    public static function post($token, $agribusiness_sign)
    {
    	$url = config('panelys-push.host')."/api/initCoopCreation";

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
        
        $data = '{
                    "name": "'.$agribusiness_sign->name.'",
                    "matriculeCooperative": "'.$agribusiness_sign->matricule.'",
                    "sigle": "'.$agribusiness_sign->sigle.'",
                    "contactLastname": "'.$agribusiness_sign->managerfistname.'",
                    "contactFirstname": "'.$agribusiness_sign->managerlastname.'",
                    "contact": "'.$agribusiness_sign->phone_pca.'",
                    "address": "'.$agribusiness_sign->address.'",
                    "area": "'.$agribusiness_sign->area.'",
                    "city": "'.$agribusiness_sign->area.'",
                    "postalCode": "00225",
                    "email": "'.$agribusiness_sign->email.'",
                    "photoCommercialRegister": "'.$path.$agribusiness_sign->photo_commercial_register.'",
                    "photoDFE": "'.$path.$agribusiness_sign->photo_dfe.'",
                    "photoPieceIdentite": "'.$path.$agribusiness_sign->picture_front_identity_document_manager.';'.$agribusiness_sign->picture_back_identity_document_manager.'",
                    "photoPieceIdentite":'.json_encode('{
                        "pca": {
                            "recto": "'.$path.$agribusiness_sign->picture_front_identity_document_pca.'",
                            "verso": "'.$path.$agribusiness_sign->picture_back_identity_document_pca.'"
                        },
                        "gerant": {
                            "recto": "'.$path.$agribusiness_sign->picture_front_identity_document_manager.'",
                            "verso": "'.$path.$agribusiness_sign->picture_back_identity_document_manager.'"
                        }
                    }').',
                    "photoProfil": "'.$path.$agribusiness_sign->portrait_photo_manager.'",
                    "fullName": "'.$agribusiness_sign->managerfistname.' '.$agribusiness_sign->managerlastname.'",
                    "lastname": "'.$agribusiness_sign->managerlastname.'",
                    "firstname": "'.$agribusiness_sign->managerfistname.'",
                    "contactDelegue": "'.str_replace(' ','',$agribusiness_sign->phone).'",
                    "emailDelegue": "'.$agribusiness_sign->email.'",
                    "cityDelegue": "'.$agribusiness_sign->city.'",
                    "delegueBirthdate": "",
                    "delegueBirthplace" : ""}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        Log::info($data);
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
        $result = $push_client->coopSave($data);
        return $result;
    }

}
