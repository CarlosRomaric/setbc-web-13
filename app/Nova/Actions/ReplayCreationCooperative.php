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
            // Build data as array - PHP will handle all escaping automatically
            $data = [
                "name" => $agribusiness_sign->name ?? '',
                "matriculeCooperative" => $agribusiness_sign->matricule ?? '',
                "sigle" => $agribusiness_sign->sigle ?? '',
                "contactLastname" => $agribusiness_sign->managerfistname ?? '',
                "contactFirstname" => $agribusiness_sign->managerlastname ?? '',
                "contact" => $agribusiness_sign->phone_pca ?? '',
                "address" => $agribusiness_sign->address ?? '',
                "area" => $agribusiness_sign->area ?? '',
                "city" => $agribusiness_sign->area ?? '',
                "postalCode" => "00225",
                "email" => $agribusiness_sign->email ?? '',
                "photoCommercialRegister" => $path.$agribusiness_sign->photo_commercial_register,
                "photoDFE" => $path.$agribusiness_sign->photo_dfe,
                "photoPieceIdentite" => [
                    "pca" => [
                        "recto" => $path.$agribusiness_sign->picture_front_identity_document_pca,
                        "verso" => $path.$agribusiness_sign->picture_back_identity_document_pca
                    ],
                    "gerant" => [
                        "recto" => $path.$agribusiness_sign->picture_front_identity_document_manager,
                        "verso" => $path.$agribusiness_sign->picture_back_identity_document_manager
                    ]
                ],
                "photoProfil" => $path.$agribusiness_sign->portrait_photo_manager,
                "fullName" => ($agribusiness_sign->managerfistname ?? '') . ' ' . ($agribusiness_sign->managerlastname ?? ''),
                "lastname" => $agribusiness_sign->managerlastname ?? '',
                "firstname" => $agribusiness_sign->managerfistname ?? '',
                "contactDelegue" => str_replace(' ', '', $agribusiness_sign->phone ?? ''),
                "emailDelegue" => $agribusiness_sign->email ?? '',
                "cityDelegue" => $agribusiness_sign->city ?? '',
                "delegueBirthdate" => "",
                "delegueBirthplace" => ""
            ];

            Log::info("ReplayCreationCooperative: Processing AgribusinessSign ID {$agribusiness_sign->id}", $data);

            try {
                $result = AgribusinessSign::retry($data);
                Log::info("ReplayCreationCooperative: Result for AgribusinessSign ID {$agribusiness_sign->id}", ['result' => $result]);

                if ($result) {
                    return Action::message('Replay réussi pour ' . $agribusiness_sign->name);
                } else {
                    return Action::danger('Échec du replay pour ' . $agribusiness_sign->name);
                }
            } catch (\Exception $e) {
                Log::error('ReplayCreationCooperative: Exception', [
                    'message' => $e->getMessage(),
                    'agribusiness_sign_id' => $agribusiness_sign->id,
                    'name' => $agribusiness_sign->name
                ]);

                return Action::danger('Erreur lors du replay pour ' . $agribusiness_sign->name . ': ' . $e->getMessage());
            }
        }

        return Action::message('Tous les replays ont été traités');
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
