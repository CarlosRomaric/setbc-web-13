<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\Agribusiness;
use App\Models\Rechargement;
use Illuminate\Http\Request;

class RechargementController extends Controller
{

    /**
     * RechargementController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

	public function updateStatus(Request $request) 
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        } 
        
        $rechargement = Rechargement::where('reference', '=', $request->get('reference'))->first();

    	if (is_null($rechargement)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Cette reférence est inexistante."
            ], 400);
        }

        $rechargement->update([
        	'status' => $request->get('status')
        ]);
    
    	return response()->json([
            	'success' => true,
            	'message' => "Modification du status du rechargement a été effectuée avec succès."
            ], 200);
    
    }
}
