<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Mail;
use App\Models\User;
use App\Models\Farmer;
use Log;
use Carbon\Carbon;

class PreventSameRequestDepotVente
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
        Log::info("Received at: ". Carbon::now());
        $ref = $this->generateRef($request);
        $request['id'] = $ref;
        $randomNumber = mt_rand(1, 99) / 100;
        usleep($randomNumber*100000);
        $key = $request->input('farmer_id').':'.$request->input('id');
        $maxRequests = 1; // Adjust as needed
        $expirationSeconds = 43200; // Adjust as needed

        $obj = json_encode([
            'farmer_id'=>$request->input('farmer_id'),
            'amount_push'=>$request->input('amount'),
            'speculation_name'=>$request->input('speculation_name'),
            'weights'=>$request->input('weights'),
        ]);
        

        if (Redis::exists($key)) {
            $stored_key = Redis::get($key);
            if($obj == $stored_key)
            {
                $this->sendEmail($request);
                return response()->json(['error' => 'Too Many Requests'], 429);
            }else{
                Redis::set($key, $obj, 'EX', $expirationSeconds);
            }
        } else {
            Redis::set($key, $obj, 'EX', $expirationSeconds);
        }

        return $next($request);

    }

    public function sendEmail(Request $request)
    {
        $user = User::find($request->user_id);
        $farmer = Farmer::find($request->farmer_id);
        $cooperative = $user->agribusiness;

        $sealeds = '';
        $weights = $request->weights;
        $weights = json_decode($weights);
        foreach ($weights as $weight) {
            $sealeds = $sealeds . ' ' . $weight->code;
        }


        $data = [
            'channel'=>'Depot Vente',
            'cooperative'=>$cooperative->name,
            'user'=> $user->firstname . ' '.$user->lastname . ' | '. $user->username,
            'farmer'=> $farmer->firstname . ' '. $farmer->lastname . ' | ' . $farmer->phone,
            'amount'=> $request->amount_push,
            'sealeds' => $sealeds
        ];




        Mail::send('emails.others.multiple-requests', ['data' => $data], function($message) {
            $message->to([
                // 'e.botcheme@panelys.com',
                'i.fleifel@panelys.com',
                // 'agbozia@panelys.com',
                // 'a.kongo@panelys.com',
                // 'j.ehui@panelys.com',
                // 'f.kouadio@panelys.com',
                // 'c.nguetta@panelys.com',
		        // 's.ehui@panelys.com'

                ])->subject('Alerte ! Transaction identique avec plusieurs tentatives');
        });
    }


    public function generateRef(Request $request)
    {
        return $request['id'];
        $obj = [
            'farmer_id'=>$request['farmer_id'],
            'user_id'=>$request['user_id'],
            'amount_push'=>$request['amount_push'],
            'weights'=>$request['weights']
        ];
        $payment_json_string = json_encode($obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ref = hash("sha256", $payment_json_string);
        return $ref;
    }
}
