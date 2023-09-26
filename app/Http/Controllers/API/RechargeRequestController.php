<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Http\Requests\API\RechargementCreateRequest;
use App\Jobs\SendRechargeRequestJob;
use App\Models\Rechargement;
use App\Models\RechargeRequest;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Mail;

class RechargeRequestController extends Controller
{

    /**
     * RechargeRequestController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param RechargementCreateRequest $request
     * @return JsonResponse
     */
    public function create(RechargementCreateRequest $request)
    {
        $user = $request->user();
        $countRechargements = Rechargement::query()
            ->where('user_id', $user->id)
            ->whereDate('created_at', Carbon::today())
            ->count();

        if ($countRechargements > 10) {
            return response()->json([
                'success' => false,
                'message' => 'Vous avez atteint le nombre de demande de rechargement autorisée par jour.'
            ], 400);
        }

        $rechargeRequest = RechargeRequest::create([
            'user_id' => $user->id,
            'amount' => $request->get('amount'),
            'longitude' => $request->get('longitude'),
            'latitude' => $request->get('latitude'),
        ]);

        $data = [
            'amount'=>$request->get('amount'),
            'delegue_name'=>auth()->user()->firstname . ' '. auth()->user()->lastname
        ];
        
        $emails = [
            'i.fleifel@panelys.com'
        ];

        $agri_business = $user->agribusiness;
        array_push($emails,$agri_business->email);
        $admins = $agri_business->users()->whereIn('type',['COOPERATIVE-SUPERVISEUR','COOPERATIVE'])->get(['email']);
        Mail::send('backend.rechargement.deleguemail',["data" => $data], function($message) use ($data,$emails) {
    		$message->to($emails,'')->subject("Demande de Rechargement d'un délégué");
		});

        SendRechargeRequestJob::dispatch($rechargeRequest);

    	if ($rechargeRequest) {
        	return response()->json([
            	'success' => true,
            	'message' => 'Recharge request has created successfully.'
        	], 200);
        }

        return response()->json([
            'success' => false,
            'message' => 'Echec d\'enregistrement.'
        ], 400);
    }

}
