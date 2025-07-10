<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\AgribusinessSign;
use App\Models\Departement;
use App\Models\Role;
use Illuminate\Http\Request;
use App\Http\Requests\API\PosIdUpdateRequest;
use App\Utilities\OSms;
use Panelys\Sms\Sms;
use Illuminate\Support\Facades\Mail;
use Carbon\Carbon;

class AgribusinessController extends Controller
{

    /**
     * AgribusinessController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

	public function updatePosId(Request $request)
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

        $agribusiness = Agribusiness::where('reference', '=', $request->get('reference'))->first();
    	if (is_null($agribusiness)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Cette coopérative est inexistant."
            ], 400);
        }

    	if ($agribusiness->reference == $request->get('reference')) {
        	return response()->json([
            	'success' => false,
            	'message' => "Ce posId existe déjà dans la base de données."
            ], 400);
        }

    	$agribusiness->update([
        	'pos_id' => $request->get('pos_id')
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => "Modification du posId effectuée avec succès."
            ], 200);

    }

	public function createAgribusiness(Request $request)
    {

    	if(is_null($request->get('username')) || is_null($request->get('posId'))){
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


		$username = $request->get('username');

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
			$agribusiness->pos_id = $request->get('posId');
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
			$user->username_panelys = $request->get('username');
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

		return response()->json([
			'success' => true,
			'message' => "Coopérative dèjà existante"
		], 200);
    }

	public function disabledAgribusiness(Request $request)
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	if(is_null($request->get('status')) || is_null($request->get('posId'))){
        	return response()->json([
            	'success' => false,
            	'message' => "Paramètres incorrectes"
            ], 403);
        }

        $agribusiness = Agribusiness::where('pos_id', '=', $request->get('posId'))->first();
		$status =  $request->get('status')==true ? 1 : 0;

    	if (is_null($agribusiness)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Cette coopérative est inexistant."
            ], 400);
        }


    	$agribusiness->update([
        	'status' => $status
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => $status==1 ? "Coopérative activée avec succès." : "Coopérative désactivée avec succès."
            ], 200);

    }

	public function updatePhoneDelegate($oldPhone, $newPhone){
		$delegate = User::where('phone','=', $oldPhone)->first();
		$delegate->phone = $newPhone;
		$delegate->save();
		return response()->json([
			'success' => true,
			'message' => "Le numero de ce Delegué  a bien été modifié",
		], 200);
	}

	public function updatePhoneCooperative($posId,  $newPhone){
		$agribusiness = Agribusiness::where('pos_id','=', $posId)->first();
		$agribusiness->phone = $newPhone;
		$agribusiness->save();
		return response()->json([
			'success' => true,
			'message' => "Le numero de cette Coopérative a bien été modifié",
		], 200);
	}

	public function index()
	{
		$agribusinesses = Agribusiness::select('name', 'reference', 'sigle')
			->where('status', 1)
			->get();

		return response()->json([
			'success' => true,
			'data' => $agribusinesses
		], 200);
	}
}
