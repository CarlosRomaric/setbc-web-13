<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Mail;
use App\Models\User;
use App\Models\Farmer;

class PreventSameRequestSync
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


        // $key = $request->input('id');
        $key = $request->input('farmer_id');
        $maxRequests = 1; // Adjust as needed
        $expirationSeconds = 60; // Adjust as needed

        $obj = json_encode([
            'farmer_id'=>$request->input('farmer_id'),
            'amount_push'=>$request->input('amount_push'),
            'speculation_name'=>$request->input('speculation_name'),
            'weights'=>$request->input('weights'),
            'created_at'=>$request->input('created_at'),
            'updated_at'=>$request->input('updated_at')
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



        return $next($request);
    }

    public function sendEmail(Request $request)
    {
        $user = User::find($request->user_id);
        $farmer = Farmer::find($request->farmer_id);
        $cooperative = $user->agribusiness;

        $sealeds = '';

        foreach ($request->weights as $weight) {
            $sealeds = $sealeds . ' ' . $weight['code'];
        }


        $data = [
            'channel'=>'synchronisation',
            'cooperative'=>$cooperative->name,
            'user'=> $user->firstname . ' '.$user->lastname . ' | '. $user->username,
            'farmer'=> $farmer->firstname . ' '. $farmer->lastname . ' | ' . $farmer->phone,
            'amount'=> $request->amount_push,
            'sealeds' => $sealeds
        ];




        Mail::send('emails.others.multiple-requests', ['data' => $data], function($message) {
            $message->to([
                'e.botcheme@panelys.com',
                'i.fleifel@panelys.com',
                'agbozia@panelys.com',
                'a.kongo@panelys.com',
                'j.ehui@panelys.com',
                'f.kouadio@panelys.com',

                ])->subject('Alerte ! Transaction identique avec plusieurs tentatives');
        });
    }
}
