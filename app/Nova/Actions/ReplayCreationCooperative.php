<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\AgribusinessSign;
use Log;

class ReplayCreationCooperative extends Action
{
    use InteractsWithQueue, Queueable;

    /**
     * Perform the action on the given models.
     *
     * @param  \Laravel\Nova\Fields\ActionFields  $fields
     * @param  \Illuminate\Support\Collection  $models
     * @return mixed
     */
    public function handle(ActionFields $fields, Collection $models)
    {
        $path = url('/storage').'/';

        foreach($models as $agribusiness_sign)
        {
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

            $data = json_decode($data,true);
            
            return AgribusinessSign::retry($data);   

        }
        return true;
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [];
    }
}
