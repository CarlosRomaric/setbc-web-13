<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\User;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use Panelys\Sms\Sms;
use App\Models\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;


class UserController extends Controller
{

    /**
     * UserController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     * @throws AuthorizationException
     */
    public function me(Request $request)
    {
        return response()->json($request->user()->load('agribusiness', 'buyer', 'roles', 'storages'));
    }

    public function updateDelegue(Request $request)
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

        // Paramètres obligatoires. Sans ce contrôle, un username absent
        // écrivait NULL dans username_panelys (le délégué perdait son compte
        // PUSH), et un phone absent devenait « WHERE phone IS NULL » : la mise
        // à jour tombait sur un compte quelconque sans téléphone.
        if (blank($request->get('username')) || blank($request->get('phone'))) {
        	return response()->json([
            	'success' => false,
            	'message' => "Paramètres incorrectes"
            ], 400);
        }

        $users = User::where('phone', '=', $request->get('phone'))->first();

    	if (is_null($users)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Cette délégué est inexistant."
            ], 400);
        }

    	// PUSH envoie le username avec ou sans « 225 » : on le remet au format
    	// unique 225 + numéro avant de le contrôler et de l'enregistrer.
    	$usernamePanelys = User::usernamePanelysAvecIndicatif($request->get('username'));

    	// On exclut le délégué qu'on met à jour : s'il porte déjà l'ancienne
    	// forme de ce numéro (sans 225), c'est justement ce qu'on vient corriger,
    	// pas un doublon.
    	if (User::existeAvecUsernamePanelys($usernamePanelys, null, $users->id)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Ce username existe déjà dans la base de données."
            ], 400);
        }

    	$users->update([
        	'username_panelys' => $usernamePanelys
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => "Modification du délégué effectuée avec succès."
            ], 200);

    }

	public function createDelegue(Request $request)
    {

    	if(is_null($request->get('username'))){
        	return response()->json([
            	'success' => false,
            	'message' => "Paramètres incorrectes"
            ], 403);
        }

    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

        // PUSH envoie le username avec ou sans « 225 » : on le remet au format
        // unique 225 + numéro avant de le contrôler et de l'enregistrer.
        $usernamePanelys = User::usernamePanelysAvecIndicatif($request->get('username'));

        // La demande garde le numéro SANS 225 (delegue_saves.username). On la
        // cherche sous toutes les formes du numéro reçu : un « +225 07 01... »
        // ou un numéro avec espaces doit retrouver « 0701... » comme le reste.
        //
        // Plusieurs demandes peuvent porter le même numéro (une refusée puis
        // une nouvelle, par exemple). On écarte les refusées (status 3) et on
        // prend en priorité la demande envoyée à PUSH (status 1), la plus
        // récente d'abord. Sans cet ordre, first() pouvait valider une vieille
        // demande et laisser la vraie bloquée à 1.
        $delegue_save = DelegueSave::whereIn('username', User::formesUsernamePanelys($request->get('username')))
            ->where('status', '<>', 3)
            ->orderByRaw('CASE WHEN status = 1 THEN 0 ELSE 1 END')
            ->orderByDesc('created_at')
            ->first();

    	if (is_null($delegue_save)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Information inexistante."
            ], 400);
        }


        // CRÉATION SOUS VERROU. Vérifier « le compte n'existe pas » puis le
        // créer en deux temps laisse une fenêtre : si PUSH rejoue son appel
        // (délai dépassé) pendant que le premier est en cours, ou si un agent
        // valide la même demande dans Nova au même moment, les deux passent
        // la vérification et créent DEUX comptes sur le même identifiant PUSH.
        //
        // lockForUpdate() pose un verrou sur la ligne de la demande jusqu'à la
        // fin de la transaction : le second appel attend, puis relit la
        // demande déjà passée à 2 et s'arrête. E-mail et SMS partent APRÈS,
        // hors transaction, pour ne pas garder le verrou pendant un appel réseau.
        $cree = DB::transaction(function () use ($delegue_save, $usernamePanelys) {
            $demande = DelegueSave::whereKey($delegue_save->getKey())->lockForUpdate()->first();

            if ($demande->status == 2 || User::existeAvecUsernamePanelys($usernamePanelys)) {
                return null;
            }

            $nouveau = new User();

            $nouveau->reference = $demande->reference;
            $nouveau->lastname = $demande->lastname;
            $nouveau->firstname = $demande->firstname;
            $nouveau->email = $demande->email;
            $nouveau->username = $demande->phone;
            $nouveau->username_panelys = $usernamePanelys;
            $nouveau->phone = $demande->phone;
            $nouveau->password = bcrypt($demande->phone);
            $nouveau->type = "DELEGUE";

            $nouveau->agribusiness_id = $demande->agribusiness_id;
            $agribusiness = Agribusiness::find($nouveau->agribusiness_id);
            $nouveau->departement = $agribusiness->departement;
            $nouveau->delegation_id = $agribusiness->delegation_id;
            $nouveau->first_activation = 1;
            $nouveau->is_active = 1;
            $nouveau->last_password_change_date = "2023-01-01 00:00:00";
            $nouveau->idSetbcDelegue = User::generateIdSetbcDelegue();
            $nouveau->save();

            //le status 2 correspond au délégués qui on été validés par le BO de de PUSH
            $demande->status = 2;
            $demande->save();

            $nouveau->roles()->attach(Role::whereName('DELEGUE')->first()->id);

            return $nouveau;
        });

    	if (is_null($cree)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Ce username existe déjà dans la base de données."
            ], 400);
        }

    	// La fonction d'envoi d'e-mail ci-dessous lit le compte via « global $user ».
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

        return response()->json([
            'success' => true,
            'message' => "Délégué ajoutée avec succés"
        ], 200);


    }


    public function toggleDelegateStatus(Request $request)
    {
        // Valider que le numéro de téléphone est fourni
        $request->validate([
            'phone' => 'required|string'
        ]);

        // Rechercher l'utilisateur par numéro de téléphone
        $user = User::where('phone', $request->phone)->first();

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'Utilisateur non trouvé avec ce numéro de téléphone'
            ], 404);
        }

        // Vérifier si l'utilisateur est de type 'DELEGUE'
        if ($user->type !== 'DELEGUE') {
            return response()->json([
                'success' => false,
                'message' => 'L\'utilisateur avec ce numéro de téléphone n\'est pas un délégué'
            ], 400);
        }

        // Vérifier si le délégué a un solde supérieur à 0
        $solde = $user->getSoldeByUser();
        if ($solde && isset($solde->object) && count($solde->object) > 0) {
            foreach ($solde->object as $data) {
                $balance = (float) $data->balance;
                if ($balance > 0) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Cet utilisateur a un solde supérieur à 0 et ne peut pas être désactivé'
                    ], 400);
                }
            }
        }

        // Inverser le statut actif
        $user->is_active = $user->is_active == 0 ? 1 : 0;
        $user->first_activation = 1;
        $user->save();

        $statusText = $user->is_active ? 'activé' : 'désactivé';

        return response()->json([
            'success' => true,
            'message' => "Le délégué a été $statusText avec succès",
            'user' => [
                'id' => $user->id,
                'phone' => $user->phone,
                'is_active' => $user->is_active
            ]
        ], 200);
    }
}
