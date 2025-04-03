<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use App\Models\RechargeRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Mail\RechargeRequestMail;
use Illuminate\Support\Facades\Mail;
use Panelys\Push\Facades\Push as PanelysPush;
use DateTime;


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

        if ($request->hasHeader('device-time')) {
            $deviceTime = new DateTime($request->header('device-time'));
            $serverTime = new DateTime();

            $diffInSeconds = abs($serverTime->getTimestamp() - $deviceTime->getTimestamp());

            $data = [
                'dateTimeApp' => $deviceTime,
            ];

            $thresholdInSeconds = 1500;

            if ($diffInSeconds > $thresholdInSeconds) {

                $emails = [
                    'i.fleifel@push-ci.com',
                    's.ehui@push-ci.com',
                    'e.botcheme@push-ci.com',
                    'a.nadou@push-ci.com'
                ];

                Mail::send('emails.others.dateTimeNonSync', ["data" => $data], function ($message) use ($data, $emails) {
                    $message->to($emails, '')->subject("Date et heure du TPE non synchronisées");
                });
            }
        }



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
