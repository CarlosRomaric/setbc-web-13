<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use App\Models\User;
use App\Models\Farmer;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;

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
        Log::info("Received at: " . Carbon::now());
        $randomNumber = mt_rand(1, 99) / 100;
        usleep($randomNumber * 100000);

        $userId = $request->input('user_id');
        $farmerId = $request->input('farmer_id');
        $codes = array_column($request->input('weights'), 'code');
        sort($codes); // Sort codes to ensure consistency
        $codesStr = implode(',', $codes);

        // Determine the DBMS and adjust the query accordingly
        $dbms = env('DB_CONNECTION', 'mysql'); // Default to MySQL if not set

        if ($dbms === 'mysql') {
            // MySQL query
            $exists = DB::table('purchases as p')
                ->join('purchase_items as pi', 'p.id', '=', 'pi.purchase_id')
                ->select('p.id')
                ->where('p.user_id', $userId)
                ->where('p.farmer_id', $farmerId)
                ->groupBy('p.id')
                ->havingRaw('GROUP_CONCAT(pi.code ORDER BY pi.code) = ?', [$codesStr])
                ->exists();
        } else {
            // SQL Server query
            $exists = DB::table('purchases as p')
                ->join('purchase_items as pi', 'p.id', '=', 'pi.purchase_id')
                ->select('p.id')
                ->where('p.user_id', $userId)
                ->where('p.farmer_id', $farmerId)
                ->groupBy('p.id')
                ->havingRaw('STRING_AGG(pi.code, \',\') WITHIN GROUP (ORDER BY pi.code) = ?', [$codesStr])
                ->exists();
        }

        if ($exists) {
            $this->sendEmail($request);
            return response()->json(['error' => 'Too Many Requests'], 429);
        }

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
            'channel' => 'synchronisation',
            'cooperative' => $cooperative->name,
            'user' => $user->firstname . ' ' . $user->lastname . ' | ' . $user->username,
            'farmer' => $farmer->firstname . ' ' . $farmer->lastname . ' | ' . $farmer->phone,
            'amount' => $request->amount_push,
            'sealeds' => $sealeds
        ];

        Mail::send('emails.others.multiple-requests', ['data' => $data], function ($message) {
            $message->to([
                'e.botcheme@panelys.com',
                'i.fleifel@panelys.com',
                'agbozia@panelys.com',
                'a.kongo@panelys.com',
                'j.ehui@panelys.com',
                'f.kouadio@panelys.com',
                'c.nguetta@panelys.com',
                's.ehui@panelys.com'
            ])->subject('Alerte ! Transaction identique avec plusieurs tentatives');
        });
    }

    public function generateRef(Request $request)
    {
        return $request['id'];
        $obj = [
            'farmer_id' => $request['farmer_id'],
            'user_id' => $request['user_id'],
            'amount_push' => $request['amount_push'],
            'weights' => $request['weights']
        ];
        $payment_json_string = json_encode($obj, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $ref = hash("sha256", $payment_json_string);
        return $ref;
    }
}