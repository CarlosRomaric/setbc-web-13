<?php

namespace App\Http\Controllers\API;

use App\Actions\FarmerKoCreate;
use App\Actions\FarmerKoUpdateExistPhone;
use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Http\Requests\API\FarmerPhoneNumberUpdateRequest;

class PanelysController extends Controller
{

    /**
     * PanelysController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

	public function updatePhoneNumber(FarmerPhoneNumberUpdateRequest $request)
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }
        $phone = str_replace('+225','',$request->get('phone'));
        $request->phone = $phone;

        $farmer = Farmer::query()
                    ->where('identifier', '=', $request->get('matricule'))
                    ->orWhere('phone', '=', $phone)
                    ->first();

    	if (is_null($farmer)) {
            (new FarmerKoCreate)->run($request);
        	return response()->json([
            	'success' => false,
            	'message' => "Ce producteur est inexistant."
            ], 400);
        }

    	if (!is_null($farmer) && $farmer->identifier != $request->get('matricule')) {
            (new FarmerKoUpdateExistPhone)->run($request);
            return response()->json([
            	'success' => false,
            	'message' => "Ce numéro existe déjà dans la base de données."
            ], 400);
        }

    	$farmer->update([
        	'older_phone' => $farmer->phone,
        	'phone' => $request->get('phone')
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => "Modification du numéro effectuée avec succcès."
            ], 200);

    }
}
