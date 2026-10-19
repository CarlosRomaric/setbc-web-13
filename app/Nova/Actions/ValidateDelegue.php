<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Role;
use Panelys\Sms\Sms;

use Mail;

class ValidateDelegue extends Action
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
        // Demandes écartées, rangées par motif pour que l'agent sache quoi faire.
        $dejaCrees = [];       // le délégué existe déjà : rien à faire
        $numeroOccupe = [];    // le numéro appartient à un AUTRE type de compte

        foreach($models as $model)
        {
            // $model EST la demande (DelegueSave) que l'agent a sélectionnée.
            // On travaille dessus directement : la rechercher à nouveau par
            // numéro pouvait tomber sur une autre demande du même numéro
            // (refusée, ou déjà validée) et créer le compte avec SES données.
            //
            // CRÉATION SOUS VERROU : PUSH peut valider la même demande par
            // l'API au même instant. lockForUpdate() fait attendre l'un des
            // deux jusqu'à la fin de l'autre ; le second relit alors la
            // demande passée à 2 et s'arrête. Voir aussi
            // UserController::createDelegue, qui pose le même verrou.
            $motif = null;

            $cree = DB::transaction(function () use ($model, &$motif) {
                $delegue_save = DelegueSave::whereKey($model->getKey())->lockForUpdate()->first();

                // GARDE ANTI-DOUBLON : créer un second compte donnerait le même
                // identifiant PUSH à deux comptes, donc le même senderNumber
                // pour leurs transferts.
                if ($delegue_save->status == 2 || User::existeAvecUsernamePanelys($delegue_save->username, 'DELEGUE')) {
                    $motif = 'deja_cree';
                    return null;
                }

                // Le numéro est porté par un compte d'un autre type (coopérative,
                // ADG...). Ce n'est pas « déjà créé » : aucun délégué n'existe,
                // mais on ne peut pas lui donner un identifiant PUSH déjà pris.
                if (User::existeAvecUsernamePanelys($delegue_save->username)) {
                    $motif = 'numero_occupe';
                    return null;
                }

                $user = new User();

                $user->reference = $delegue_save->reference;
                $user->lastname = $delegue_save->lastname;
                $user->firstname = $delegue_save->firstname;
                $user->email = $delegue_save->email;
                $user->username = $delegue_save->phone;
                // Le username de la demande est le téléphone SANS « 225 ». On
                // ajoute l'indicatif pour avoir le même format que les délégués
                // validés par l'API.
                $user->username_panelys = User::usernamePanelysAvecIndicatif($delegue_save->username);
                $user->phone = $delegue_save->phone;
                $user->password = bcrypt($delegue_save->phone);
                $user->type = "DELEGUE";

                $user->agribusiness_id = $delegue_save->agribusiness_id;
                $agribusiness = Agribusiness::find($user->agribusiness_id);
                $user->departement = $agribusiness->departement;
                $user->first_activation = 1;
                $user->is_active = 1;
                $user->last_password_change_date = "2023-01-01 00:00:00";
                $user->save();

                //le status 2 correspond au délégués qui on été validés par le BO de de PUSH
                $delegue_save->status = 2;
                $delegue_save->save();

                $user->roles()->attach(Role::whereName('DELEGUE')->first()->id);

                return $user;
            });

            if (is_null($cree)) {
                if ($motif === 'numero_occupe') {
                    $numeroOccupe[] = $model->username;
                } else {
                    $dejaCrees[] = $model->username;
                }
                continue;
            }

            // E-mail et SMS partent après la transaction : on ne garde pas le
            // verrou pendant un appel réseau. La fonction d'envoi d'e-mail lit
            // le compte via « global $user ».
            global $user;
            $user = $cree;

            $data = ['user' => $user,'password'=>$user->phone];
               Mail::send('backend.user.mail', $data, function($message)
            {
                global $user;
                $message->to([$user->email,'i.fleifel@gmail.com','e.botcheme@panelys.com'], $user->lastname.' '.$user->firstname)->subject('Création de compte délégué');
            });
    
    
            $sms = new Sms();
           // $sms->getTokenFromConsumerKey();
            //$sms->sendSms('tel:+225'.$user->phone,'tel:+225'.$user->phone, "[SETBC] Vos accès pour l'applicattion mobile. Login: ".$user->username." Mot de passe: ".$user->username);
            $sms->send([$user->phone], "[SETBC] Vos accès pour l'application mobile. Login: ".$user->username." Mot de passe: ".$user->username);
        }

        $messages = [];

        if (count($dejaCrees) > 0) {
            $messages[] = 'Délégué déjà créé, rien fait pour : ' . implode(', ', $dejaCrees) . '.';
        }

        if (count($numeroOccupe) > 0) {
            $messages[] = 'Aucun délégué créé : numéro déjà utilisé par un autre type de compte (coopérative, ADG...) : '
                . implode(', ', $numeroOccupe) . '.';
        }

        if (count($messages) > 0) {
            return Action::danger(implode(' ', $messages));
        }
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
