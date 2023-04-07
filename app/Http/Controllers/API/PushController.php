<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\RechargeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Mail\RechargeRequestMail;
use Illuminate\Support\Facades\Mail;
use Panelys\Push\Facades\Push as PanelysPush;


class PushController extends Controller
{

    /** 
     * 
     * PushController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function balance(Request $request)
    {
        $data = PanelysPush::balanceByUsername($request->user()->username_panelys);
    	
    	if ($data['success']) {
        	return response()->json([
            	'success' => true,
            	'message' => 'Balance information has returned successfully.',
            	'data' => $data['data']
        	], 200);
        }
    
        return response()->json([
            'success' => false,
            'message' => 'Balance information retrieving error.'
        ], 400);
    }

	public function transfer(Request $request) 
    {
    	$amount = $request->get('amount');
    	$posId = $request->get('pos_id');
    	$senderNumber = $request->get('sender_number');
    	$receiverNumber = $request->get('receiver_number');
    
        $data = PanelysPush::transfer($amount, $posId, $senderNumber, $receiverNumber);
        	
    	if ($data['success']) {
        	return response()->json([
            	'success' => true,
            	'message' => 'The transfer of UV to the farmer has been successfully completed.',
            	'data' => $data['data']
        	], 200);
        }
    
        return response()->json([
            'success' => false,
            'message' => 'The transfer of UV to the farmer failed.'
        ], 400);
    }

}
