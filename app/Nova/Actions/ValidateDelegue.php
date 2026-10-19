<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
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
        // Demandes écartées parce que le délégué existe déjà (voir plus bas).
        $dejaCrees = [];

        foreach($models as $model)
        {
            // $model EST la demande (DelegueSave) que l'agent a sélectionnée.
            // On travaille dessus directement : la rechercher à nouveau par
            // numéro pouvait tomber sur une autre demande du même numéro
            // (refusée, ou déjà validée) et créer le compte avec SES données.
            $delegue_save = $model;

            // GARDE ANTI-DOUBLON : PUSH a peut-être déjà validé ce délégué par
            // l'API (create-delegue), ou l'action a déjà été lancée. Créer un
            // second compte donnerait le même identifiant PUSH à deux comptes,
            // donc le même senderNumber pour leurs transferts. On saute la
            // demande et on le signale à l'agent.
            if (
                $delegue_save->status == 2
                || User::existeAvecUsernamePanelys($model->username)
            ) {
                $dejaCrees[] = $model->username;
                continue;
            }

            global $user;
            $user = new User();
    
            $user->reference = $delegue_save->reference;
            $user->lastname = $delegue_save->lastname;
            $user->firstname = $delegue_save->firstname;
            $user->email = $delegue_save->email;
            $user->username = $delegue_save->phone;
            // $model est une fiche DelegueSave : son username est le téléphone
            // SANS « 225 ». On ajoute l'indicatif pour avoir le même format
            // que les délégués validés par l'API.
            $user->username_panelys = User::usernamePanelysAvecIndicatif($model->username);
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
                 $delegue_save->update();
    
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
    
            $user->roles()->attach(Role::whereName('DELEGUE')->first()->id);
        }

        if (count($dejaCrees) > 0) {
            return Action::danger(
                'Délégué déjà créé, rien fait pour : ' . implode(', ', $dejaCrees)
            );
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
