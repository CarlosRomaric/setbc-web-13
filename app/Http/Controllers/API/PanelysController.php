<?php

namespace App\Http\Controllers\API;

use App\Actions\FarmerKoCreate;
use App\Actions\FarmerKoUpdateExistPhone;
use App\Http\Controllers\Controller;
use App\Models\Farmer;
use App\Http\Requests\API\FarmerPhoneNumberUpdateRequest;
use Illuminate\Http\Request;

class PanelysController extends Controller
{

    /**
     * PanelysController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * Retour KYC de Push (pc-acquirer NoPanelysService.updateFarmerKyc) :
     * {matricule, customerReference, phoneNumber, kycOk}, réponse {success: true}.
     *
     * Était une closure publique dans routes/api.php : n'importe qui pouvait
     * passer le KYC d'un producteur à 0 ou à 1 (pentest, lot 3). Push l'appelle
     * déjà connecté avec le compte partenaire « panelys ».
     */
    public function updateFarmerKyc(Request $request)
    {
        if (! $request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé.",
            ], 403);
        }

        // Push peut envoyer le matricule en nombre et kycOk en texte (« false ») :
        // boolean() lit « false », « 0 » et « off » comme faux.
        $matricule = $request->filled('matricule') ? (string) $request->input('matricule') : null;
        $kyc = $request->boolean('kycOk', true) ? '1' : '0';
        $updated = 0;
        if ($matricule) {
            $updated = Farmer::where('identifier', $matricule)->update(['kyc' => $kyc]);
        }

        return response()->json([
            'success' => true,
            'updated' => $updated,
            'matricule' => $matricule,
            'kyc' => $kyc,
        ]);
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
        	'phone' => $phone
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => "Modification du numéro effectuée avec succcès."
            ], 200);

    }
}
