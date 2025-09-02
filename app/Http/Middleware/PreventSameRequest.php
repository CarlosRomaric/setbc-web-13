<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Mail;
use App\Models\User;
use App\Models\Farmer;

class PreventSameRequest
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure(\Illuminate\Http\Request): (\Illuminate\Http\Response|\Illuminate\Http\RedirectResponse)  $next
     * @return \Illuminate\Http\Response|\Illuminate\Http\RedirectResponse
     */
    public function handle(Request $request, Closure $next)
    {
        // Check for hash - either directly or extracted from date field
        $hash = $request->input('hash');
        
        // If hash is empty, check date field for hash value
        if (empty($hash)) {
            // Check date field for | or # separator
            $dateField = $request->input('sms.body.date');
            if ($dateField && (strpos($dateField, '|') !== false || strpos($dateField, '#') !== false)) {
                $parts = preg_split('/[|#]/', $dateField);
                if (count($parts) > 1) {
                    $hash = $parts[1];
                }
            }
        }
        
        // Process hash if found
        if (!empty($hash)) {
            $hashKey = 'hash:' . $hash;
            
            if (Redis::exists($hashKey)) {
                return response()->json(['error' => 'Duplicate request hash'], 429);
            } else {
                Redis::set($hashKey, 'processed', 'EX', 43200);
            }
        }

        if ($request->input('sms.body.reference') != 'DVT') {
            $key = $request->input('sms.senderNumber') . ':' . $request->input('sms.body.reference');

            $ref = $this->generateRef($request);
            $request['id'] = $ref;

            $maxRequests = 1; // Adjust as needed
            $expirationSeconds = 43200; // Adjust as needed

            $obj = json_encode([
                'Contact_prod' => $request->input('sms.body.Contact_prod'),
                'Mt_a_payer' => $request->input('sms.body.Mt_a_payer'),
                'Qte_achete' => $request->input('sms.body.Qte_achete'),
                'ID_Del_pist' => $request->input('sms.body.ID_Del_pist'),
                'year_id' => $request->input('sms.body.year_id')
            ]);


            if (Redis::exists($key)) {
                $stored_key = Redis::get($key);
                if ($obj == $stored_key) {
                    $this->sendEmail($request);
                    return response()->json(['error' => 'Too Many Requests'], 429);
                }
            } else {
                Redis::set($key, $obj, 'EX', $expirationSeconds);
            }
        } else {

            $key = $request->input('sms.senderNumber') . ':' . $request->input('sms.body.Contact_prod');

            $ref = $this->generateRef($request);
            $request['id'] = $ref;

            $maxRequests = 1; // Adjust as needed
            $expirationSeconds = 43200; // Adjust as needed

            $obj = json_encode([
                'Contact_prod' => $request->input('sms.body.Mt_a_payer'),
                'Mt_a_payer' => $request->input('sms.body.Qte_achete'),
                'Qte_achete' => $request->input('sms.body.ID_Del_pist'),
                'ID_Del_pist' => $request->input('sms.body.year_id'),
                'year_id' => $request->input('sms.body.date')
            ]);


            if (Redis::exists($key)) {
                $stored_key = Redis::get($key);
                if ($obj == $stored_key) {
                    $this->sendEmail($request);
                    return response()->json(['error' => 'Too Many Requests'], 429);
                }
            } else {
                Redis::set($key, $obj, 'EX', $expirationSeconds);
            }


        }



        return $next($request);
    }

    public function generateRef(Request $request)
    {
        return $request['sms.body.reference'];
        $obj = [
            'farmer_id' => $request['sms.body.Contact_prod'],
            'user_id' => $request['sms.body.ID_Del_pist'],
            'amount_push' => $request['sms.body.Mt_a_payer'],
            'weights' => $request['sms.body.Qte_achete']
        ];
        $payment_json_string = json_encode($obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ref = hash("sha256", $payment_json_string);
        return $ref;
    }


    public function sendEmail(Request $request)
    {

        

        if ($request->input('sms.body.reference') != 'DVT') {
            $user = User::find($request->input('sms.body.ID_Del_pist'));
            $farmer = Farmer::wherePhone($request->input('sms.body.Contact_prod'))->get()->first();
            $cooperative = $user->agribusiness;
            $sealeds = '';

        } else {
            $user = User::find($request->input('sms.body.year_id'));
            $farmer = Farmer::wherePhone($request->input('sms.body.Mt_a_payer'))->get()->first();
            $cooperative = $user->agribusiness;
            $sealeds = '';
        }



        $data = [
            'channel' => 'synchronisation',
            'cooperative' => $cooperative->name,
            'user' => $user->firstname . ' ' . $user->lastname . ' | ' . $user->username,
            'farmer' => $farmer->firstname . ' ' . $farmer->lastname . ' | ' . $farmer->phone,
            'amount' => $request->input('sms.body.Mt_a_payer'),
            'sealeds' => $sealeds
        ];




        Mail::send('emails.others.multiple-requests', ['data' => $data], function ($message) {
            $message->to([
                // 'e.botcheme@panelys.com',
                'i.fleifel@panelys.com',
                's.ehui@panelys.com',
                // 'agbozia@panelys.com',
                // 'a.kongo@panelys.com',
                // 'j.ehui@panelys.com',
                // 'f.kouadio@panelys.com',

            ])->subject('Alerte ! Transaction identique avec plusieurs tentatives');
        });
    }
}