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
        Log::info("user id is::::");
        Log::info($userId);
        if (is_null($userId)) {
            $userId = auth()->user()->id;
        }
        $farmerId = $request->input('farmer_id');
        $weight = $request->input('weights');
        if (is_string($weight)) {
            $weight = json_decode($weight, true);
        }
        $codes = array_column($weight, 'code');
        sort($codes); // Sort codes to ensure consistency
        $codesStr = implode(',', $codes);
        Log::info("codesStr");
        Log::info($codesStr);

        if ($codesStr == '') {
            return response()->json(['error' => 'Too Many Requests'], 200);
        }

        // Determine the DBMS and adjust the query accordingly
        $dbms = env('DB_CONNECTION', 'mysql'); // Default to MySQL if not set
        $dbms = 'mysql';
        $dbms = 'sqlserver';
        if ($dbms === 'mysql') {
            // MySQL raw query
            $exists = DB::select(DB::raw("
                SELECT p.id AS purchase_id
                FROM purchases p
                JOIN purchase_items pi ON p.id = pi.purchase_id
                WHERE p.user_id = :userId
                AND p.farmer_id = :farmerId
                GROUP BY p.id
                HAVING GROUP_CONCAT(pi.code ORDER BY pi.code) = :codesStr
                LIMIT 1
            "), [
                'userId' => $userId,
                'farmerId' => $farmerId,
                'codesStr' => $codesStr
            ]);
        } else {
            // SQL Server raw query
            $exists = DB::select(DB::raw("
                WITH AggregatedPurchases AS (
                    SELECT p.id AS purchase_id,
                           STRING_AGG(pi.code, ',') WITHIN GROUP (ORDER BY pi.code) AS items_codes
                    FROM purchases p
                    JOIN purchase_items pi ON p.id = pi.purchase_id
                    WHERE p.user_id = :userId
                    AND p.farmer_id = :farmerId
                    GROUP BY p.id
                )
                SELECT purchase_id
                FROM AggregatedPurchases
                WHERE items_codes = :codesStr
            "), [
                'userId' => $userId,
                'farmerId' => $farmerId,
                'codesStr' => $codesStr
            ]);
        }

        Log::info("exists");
        Log::info(json_encode($exists));


        if (!empty($exists) && sizeof($weight) > 1) {
            $this->sendEmail($request);
            return response()->json(['error' => 'Too Many Requests'], 200);
        }

        return $next($request);
    }

    public function sendEmail(Request $request)
    {
        $user = User::find($request->user_id);
        if (is_null($user)) {
            $user = auth()->user();
        }
        $farmer = Farmer::find($request->farmer_id);
        $cooperative = $user->agribusiness;

        $sealeds = '';

        $weights = $request->weights;
        if (is_string($weights)) {
            $weights = json_decode($weights, true);
        }

        foreach ($weights as $weight) {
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