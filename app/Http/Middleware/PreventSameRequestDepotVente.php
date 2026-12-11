<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use App\Models\User;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Support\IdTerminal;
use Illuminate\Support\Facades\Log;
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
        // Log::info("Received at: " . Carbon::now());
        $randomNumber = mt_rand(1, 99) / 100;
        usleep($randomNumber * 100000);

        // Un id dans l'adresse différent de celui du corps : requête forgée (voir
        // Support\IdTerminal). Le contrôleur et ce filtre lisent tous deux
        // input('id') ; on refuse ce qui pourrait les faire diverger.
        if (IdTerminal::estAmbigu($request)) {
            return IdTerminal::refus();
        }

        // Get the ID from the request
        $requestId = $request->input('id');

        // Vérifier et poser la clé en UNE commande atomique (SETNX) : avec
        // « exists » puis « set », deux envois identiques simultanés voyaient tous
        // deux la clé absente et passaient.
        $redisKey = "depotvente_request:" . $requestId;
        if (! Redis::setnx($redisKey, 'processed')) {
            // Log::info("Request ID already exists in Redis: " . $requestId);
            $this->sendEmail($request);
            return response()->json(['error' => 'Too Many Requests'], 429);
        }

        $userId = auth()->user()->id;
        $farmerId = $request->input('farmer_id');
        $farmer = Farmer::where('identifier', $farmerId)->orWhere('id', $farmerId)->first();

        if (!is_null($farmer)) {
            $farmerId = $farmer->id;
        }

        $weight = $request->input('weights');
        if (is_string($weight)) {
            $weight = json_decode($weight, true);
        }
        $codes = array_column($weight, 'code');
        sort($codes); // Sort codes to ensure consistency
        $codesStr = implode(',', $codes);
        // Log::info("codesStr");
        // Log::info($codesStr);

        if ($codesStr == '') {
            return response()->json(['error' => 'Too Many Requests'], 429);
        }

        // Determine the DBMS and adjust the query accordingly
        // Driver de la connexion ouverte (« sqlsrv » en qualité/production,
        // « mysql » en local et en test), comme PreventSameRequestSync : la valeur
        // forcée à « sqlserver » rendait le dépôt-vente impossible hors SQL Server.
        $dbms = DB::connection()->getDriverName();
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
            // Note: This query uses only 3 parameters (userId, farmerId, codesStr) to avoid the 2100 binding limit
            // The codes are compared as a concatenated string, not individual parameters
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
                SELECT TOP 1 purchase_id
                FROM AggregatedPurchases
                WHERE items_codes = :codesStr
            "), [
                'userId' => $userId,
                'farmerId' => $farmerId,
                'codesStr' => $codesStr
            ]);
        }

        // Log::info("exists");
        // Log::info(json_encode($exists));

        if (!empty($exists) && sizeof($weight) > 1) {
            $this->sendEmail($request);
            return response()->json(['error' => 'Too Many Requests'], 429);
        }

        // La clé vient d'être posée par cette requête (le cas « déjà présente »
        // a répondu 429 plus haut).
        return $this->passerEtLibererSiEchec($request, $next, $redisKey);
    }

    /**
     * Un envoi raté ne doit pas condamner ses renvois.
     *
     * La clé posée AVANT le traitement n'expire pas : si cette 1re requête échoue
     * (scellé refusé, producteur introuvable, 500...), chaque renvoi du terminal
     * prenait 429 — et sur un 429 le terminal EFFACE l'achat. On retire donc la clé
     * quand la réponse n'est pas un succès, et seulement si c'est CETTE requête qui
     * l'a posée. Le 429 reste pour un doublon en cours et pour un achat réussi.
     *
     * Garde-fou argent : si l'achat de cet id terminal est déjà en base AVEC ses
     * sacs (ex. achat en ligne enregistré IMPAYE après un paiement en échec ou en
     * timeout), la clé est conservée, exactement comme avant : un renvoi ne doit
     * pas pouvoir relancer un versement.
     */
    private function passerEtLibererSiEchec(Request $request, Closure $next, string $redisKey)
    {
        try {
            $response = $next($request);
        } catch (\Throwable $e) {
            $this->libererSiRienEnregistre($request, $redisKey);
            throw $e;
        }

        if ($this->estUnEchec($response)) {
            $this->libererSiRienEnregistre($request, $redisKey);
        }

        return $response;
    }

    private function libererSiRienEnregistre(Request $request, string $redisKey): void
    {
        $id = $request->input('id');
        if (empty($id)) {
            return;
        }

        try {
            $dejaEnregistre = Purchase::where('reference_synchro', $id)
                ->whereHas('purchaseItems')
                ->exists();
        } catch (\Throwable $e) {
            // Base injoignable : on ne sait pas, on garde la clé (prudence).
            return;
        }

        if (! $dejaEnregistre) {
            Redis::del($redisKey);
        }
    }

    private function estUnEchec($response): bool
    {
        if (! is_object($response) || ! method_exists($response, 'getStatusCode')) {
            return false;
        }

        if ($response->getStatusCode() >= 400) {
            return true;
        }

        $data = json_decode((string) $response->getContent(), true);

        return is_array($data) && array_key_exists('success', $data) && $data['success'] === false;
    }

    public function sendEmail(Request $request)
    {
        // Récupération de l'utilisateur
        $user = User::find($request->user_id);
        if (is_null($user)) {
            $user = auth()->user();
        }

        // Récupération du producteur avec toutes les conditions possibles
        $farmer = Farmer::where('id', $request->farmer_id)
            ->orWhere('identifier', $request->farmer_id)
            ->orWhere('phone', $request->phone ?? '')
            ->first();

        // Vérification que les objets existent avant d'accéder à leurs propriétés
        $userData = 'Utilisateur inconnu';
        if ($user) {
            $userData = $user->firstname . ' ' . $user->lastname . ' | ' . $user->username;
        }

        $farmerData = 'Producteur inconnu';
        if ($farmer) {
            $farmerData = $farmer->firstname . ' ' . $farmer->lastname . ' | ' . $farmer->phone;
        }

        $cooperativeName = 'Coopérative inconnue';
        if ($user && $user->agribusiness) {
            $cooperativeName = $user->agribusiness->name;
        }

        $sealeds = '';
        $weights = $request->weights;
        if (is_string($weights)) {
            $weights = json_decode($weights, true);
        }

        if (is_array($weights)) {
            foreach ($weights as $weight) {
                $sealeds = $sealeds . ' ' . ($weight['code'] ?? '');
            }
        }

        $data = [
            'channel' => 'Depot Vente',
            'cooperative' => $cooperativeName,
            'user' => $userData,
            'farmer' => $farmerData,
            'amount' => $request->amount_push ?? 0,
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

}
