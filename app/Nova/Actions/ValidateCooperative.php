<?php

namespace App\Nova\Actions;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Collection;
use Laravel\Nova\Actions\Action;
use Laravel\Nova\Fields\ActionFields;
use Laravel\Nova\Fields\Text;

use App\Models\AgribusinessSign;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Departement;
use App\Models\Role;

use Carbon\Carbon;
use Mail;
use App\Utilities\OSms;
use Panelys\Sms\Sms;

class ValidateCooperative extends Action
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
        foreach($models as $model)
        {
            $username = $model->phone_pca;

            if (substr($username, 0, 3) === '225') {
                $username = substr($username, 3); // Remove the first 3 characters
            }
            
            $agribusiness_sign = AgribusinessSign::where('phone_pca', '=', $username)->first();
            if(is_null($agribusiness_sign))
            {
                $agribusiness_sign = AgribusinessSign::where('phone', '=', $username)->first();
            }
    
            $agribusiness = Agribusiness::where('reference', '=', $agribusiness_sign->matricule)->first();
    
            if (is_null($agribusiness)) {
    
                $departement = Departement::find($agribusiness_sign->departement);
                $agribusiness = new Agribusiness;
                $agribusiness->name = $agribusiness_sign->name;
                $agribusiness->reference = $agribusiness_sign->matricule;
                $agribusiness->sigle = $agribusiness_sign->sigle;
                $agribusiness->address = $agribusiness_sign->address;
                $agribusiness->email = $agribusiness_sign->email;
                $agribusiness->created_year = date('Y');
                $agribusiness->sms_amount = 0;
                $agribusiness->delegation_id = $agribusiness_sign->delegation_id;
                $agribusiness->departement = $departement->name;
                $agribusiness->city = $agribusiness_sign->address;
                $agribusiness->phone = ($agribusiness_sign->created_at >= "2024-02-07 00:00:00") ? $agribusiness_sign->phone_pca : $agribusiness_sign->phone;
                $agribusiness->manager = $agribusiness_sign->managerfistname.' '.$agribusiness_sign->managerlastname;
                $agribusiness->pos_id = $fields->pos_id;
                $agribusiness->status = 1;
                $agribusiness->created_at = Carbon::now();
                $agribusiness->updated_at = Carbon::now();
                $agribusiness->save();
    
                global $user;
    
                $user = new User;
                $user->reference = $agribusiness_sign->phone;
                $user->lastname = $agribusiness_sign->managerlastname;
                $user->firstname = $agribusiness_sign->managerfistname;
                $user->delegation_id = '';
                $user->email = $agribusiness_sign->email;
                $user->username = $agribusiness_sign->phone;
                $user->username_panelys = $username;
                $user->phone = $agribusiness_sign->phone;
                $user->type = 'COOPERATIVE';
                $user->agribusiness_id = $agribusiness->id;
                $user->buyer_id = null;
                $user->is_active = 1;
                $user->password = bcrypt(trim($agribusiness_sign->phone));
                //$sms = new OSms();
                $sms = new Sms();
                //$sms->getTokenFromConsumerKey();
                //$sms->sendSms('tel:+225'.$user->phone,'tel:+225'.$user->phone, "[SETBC] Vos accès à votre espace. Login: ".$user->username." Mot de passe: ".$user->phone);
                $sms->send([$user->phone], "[SETBC] Vos accès à votre espace. Login: ".$user->username." Mot de passe: ".$user->phone);
    
                $data = ['user' => $user, 'password' => $user->phone, 'phone_pca'=>$agribusiness_sign->phone_pca];
    
                Mail::send('backend.user.mail', $data, function($message) {
                    global $user;
                    $message->to([
                        $user->email,
                        'i.fleifel@panelys.com',
                        'e.botcheme@panelys.com',
                        'c.nguetta@panelys.com',
                        'ekjd06@yahoo.fr',
                        'agbozia@panelys.com',
                        'a.nadou@panelys.com'
                    ], $user->lastname.' '.$user->firstname)->subject('Création de compte admin coopérative');
                });
    
                if ($user->save()) {
    
                    $user->roles()->sync(Role::whereName('ADMIN. COOPERATIVE')->first()->id);
    
                    return response()->json([
                        'success' => true,
                        'message' => "Coopérative ajoutée avec succés"
                    ], 200);
                }
            }
        }
    }

    /**
     * Get the fields available on the action.
     *
     * @return array
     */
    public function fields()
    {
        return [
            Text::make('POS ID', 'pos_id'),
        ];
    }
}
