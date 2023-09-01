<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;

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

        $key = $request->input('sms.senderNumber');
        $maxRequests = 1; // Adjust as needed
        $expirationSeconds = 120; // Adjust as needed

        $obj = json_encode([
            'Contact_prod'=>$request->input('sms.body.Contact_prod'),
            'Mt_a_payer'=>$request->input('sms.body.Mt_a_payer'),
            'Qte_achete'=>$request->input('sms.body.Qte_achete'),
            'ID_Del_pist'=>$request->input('sms.body.ID_Del_pist'),
            'year_id'=>$request->input('sms.body.year_id')
        ]);
        

        if (Redis::exists($key)) {
            $stored_key = Redis::get($key);
            if($obj == $stored_key)
            {
                return response()->json(['error' => 'Too Many Requests'], 429);
            }
        } else {
            Redis::set($key, $obj, 'EX', $expirationSeconds);
        }

        return $next($request);
    }
}
