<?php

namespace App\Models;
use Log;
class AgribusinessSign extends Model
{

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
        
        $data = '{"name": "'.$agribusiness_sign->name.'",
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
                    "lastname": "'.$agribusiness_sign->deleguelastname.'",
                    "firstname": "'.$agribusiness_sign->deleguefirstname.'",
                    "contactDelegue": "'.$agribusiness_sign->deleguecontact.'",
                    "emailDelegue": "'.$agribusiness_sign->delegueemail.'",
                    "cityDelegue": "'.$agribusiness_sign->deleguecity.'",
                    "delegueBirthdate": "'.$agribusiness_sign->deleguebirthdate.'",
                    "delegueBirthplace" : "'.$agribusiness_sign->deleguebirthplace.'"}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);
        Log::info($data);
        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        Log::info(json_encode($resp));
        curl_close($curl);

        return json_decode($resp);
    }

    

}
