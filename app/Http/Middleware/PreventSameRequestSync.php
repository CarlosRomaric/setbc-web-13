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
        // Log::info("Received at: " . Carbon::now());
        $randomNumber = mt_rand(1, 99) / 100;
        usleep($randomNumber * 100000);

        // Un id dans l'adresse différent de celui du corps : requête forgée. Le
        // contrôleur et ce filtre doivent parler du MÊME achat, sinon la clé
        // pourrait être libérée en contrôlant un id pendant que l'achat (et son
        // virement) s'écrit sous l'autre.
        if (IdTerminal::estAmbigu($request)) {
            return IdTerminal::refus();
        }

        // Generate CRC32 hash from request
        $hash = $this->generateCrc32Hash($request);
        // Log::info("Generated hash: " . $hash);

        $redisKey = "hash:" . $hash;

        // Vérifier et poser la clé en UNE commande atomique (SETNX) : avec
        // « exists » puis « set », deux envois identiques simultanés voyaient tous
        // deux la clé absente et passaient. Vrai seulement si c'est cette requête
        // qui pose la clé : quand on laisse passer une mise à jour alors que la clé
        // existait, on ne la retire jamais.
        $clePoseeParCetteRequete = (bool) Redis::setnx($redisKey, 'processed');
        if (! $clePoseeParCetteRequete) {
            // Log::info("Hash already exists in Redis: " . $hash);

            // Check if this is a PAYEE purchase with no items that should be allowed to pass
            $shouldAllowUpdate = $this->shouldAllowPurchaseUpdate($request)
                || $this->isAbandonedPurchase($request);

            if ($shouldAllowUpdate) {
                // Log::info("Allowing PAYEE purchase with no items to proceed for update: " . $hash);
            } else {
                $this->sendEmail($request);
                return response()->json(['error' => 'Too Many Requests'], 429);
            }
        }

        $userId = $request->input('user_id');
        // Log::info("user id is::::");
        // Log::info($userId);
        if (is_null($userId)) {
            $userId = auth()->user()->id;
        }
        $farmerId = $request->input('farmer_id');
        $farmer = Farmer::where('identifier',$farmerId)->orWhere('id',$farmerId)->first();
    
        if(!is_null($farmer)){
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

        /**
         * ON DEMANDE AU MOTEUR RÉELLEMENT CONNECTÉ — on ne le suppose plus.
         *
         * Les deux requêtes ci-dessous font la même chose, mais dans deux dialectes :
         * GROUP_CONCAT n'existe que sur MySQL, STRING_AGG ... WITHIN GROUP que sur
         * SQL Server. Envoyer l'une à l'autre lève une erreur de syntaxe.
         *
         * Le choix se faisait auparavant à la main :
         *
         *     $dbms = env('DB_CONNECTION', 'mysql');
         *     // $dbms = 'mysql';
         *     $dbms = 'sqlserver';      // ← on basculait cette ligne à la main
         *
         * C'était juste pour la production et la qualité (SQL Server), mais cela
         * rendait la branche MySQL inatteignable : sur les machines de développement,
         * la requête SQL Server partait vers MariaDB, échouait, et AUCUN achat ne
         * pouvait aboutir en local.
         *
         * getDriverName() renvoie le driver de la connexion ouverte : « mysql » en
         * local, « sqlsrv » en qualité et en production. La bonne requête part donc
         * toute seule, sans rien à basculer avant un déploiement — et sans rien à
         * oublier de rebasculer après.
         *
         * ⚠️ Pourquoi PAS env('DB_CONNECTION') : env() ne fonctionne plus dès que la
         * configuration est mise en cache (« php artisan config:cache », que fait
         * « optimize »). Laravel saute alors le chargement du .env, env() renvoie
         * null, et le défaut « mysql » l'emporterait — donc la requête MySQL partirait
         * vers SQL Server en production. C'est très probablement ce que la ligne codée
         * en dur évitait.
         *
         * Le comportement en production est INCHANGÉ : getDriverName() y vaut
         * « sqlsrv », donc la branche SQL Server, exactement comme avant.
         */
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

        // Log::info("exists");
        // Log::info(json_encode($exists));


        if (!empty($exists) && sizeof($weight) > 1) {
            $this->sendEmail($request);
            return response()->json(['error' => 'Too Many Requests'], 429);
        }

        if (! $clePoseeParCetteRequete) {
            return $next($request);
        }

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
        // Only send email notifications if amount_push > 0
        $amountPush = (int) ($request->amount_push ?? 0);

        if ($amountPush <= 0) {
            Log::info('PreventSameRequestSync: Skipping email notification (amount_push = 0)', [
                'farmer_id' => $request->farmer_id,
                'user_id' => $request->user_id ?? auth()->user()->id ?? null
            ]);
            return;
        }

        // Récupération de l'utilisateur
        $user = User::find($request->user_id);
        if (is_null($user)) {
            $user = auth()->user();
        }

        // Récupération du producteur avec toutes les conditions possibles
        // Comme dans la méthode storeFromSms du PurchaseController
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
            'channel' => 'synchronisation',
            'cooperative' => $cooperativeName,
            'user' => $userData,
            'farmer' => $farmerData,
            'amount' => $amountPush,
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

        Log::info('PreventSameRequestSync: Email notification sent', [
            'farmer_id' => $request->farmer_id,
            'user_id' => $request->user_id ?? auth()->user()->id ?? null,
            'amount_push' => $amountPush
        ]);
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

    public function generateWeightObject(Request $request)
    {
        $weights = $request->input('weights');
        if (is_string($weights)) {
            $weights = json_decode($weights, true);
        }

        // Transform weights array to the required format
        $transformedWeights = [];
        if (is_array($weights)) {
            foreach ($weights as $weight) {
                $transformedWeights[] = [
                    'c' => $weight['code'] ?? '',
                    'w' => (int)($weight['weight'] ?? 0)
                ];
            }
        }

        $obj = [
            'w' => $transformedWeights,
            'farmer_id' => $request->input('farmer_id'),
            'user_id' => auth()->user()->id ?? $request->input('user_id'),
        ];

        /**
         * UN DEMI-SAC REPASSE SUR LE MÊME SCELLÉ : L'ID DE L'ACHAT LE DISTINGUE.
         *
         * Le sac se remplit en plusieurs achats : même scellé, même producteur, même
         * délégué, souvent même poids entier. Sans l'id, le 2e achat avait le hash
         * du 1er et prenait 429 (cas P-581-1169 du 02/11/2026). L'id n'est ajouté
         * QUE pour le demi-sac : 23 % des renvois du terminal changent d'id, et les
         * achats en sacs pleins gardent donc exactement la protection d'avant —
         * leurs clés existantes restent valables.
         */
        if ($request->boolean('is_demi_sac')) {
            $obj['id'] = $request->input('id');
        }

        return $obj;
    }

    public function generateCrc32Hash(Request $request)
    {
        $weightObject = $this->generateWeightObject($request);
        // Log::info("Weight Object: " . json_encode($weightObject));

        $jsonString = json_encode($weightObject, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        
        $crc = $this->crc32($jsonString);
        
        return sprintf('%08x', $crc & 0xFFFFFFFF);
    }

    private function crc32($input)
    {
        $crcTable = $this->generateCrcTable();
        $crc = 0xFFFFFFFF;
        $bytes = unpack('C*', $input);

        foreach ($bytes as $b) {
            $crc = $crcTable[($crc ^ $b) & 0xFF] ^ ($crc >> 8);
        }

        return $crc ^ 0xFFFFFFFF;
    }

    private function generateCrcTable()
    {
        $polynomial = 0xEDB88320;
        $table = [];

        for ($i = 0; $i < 256; $i++) {
            $c = $i;
            for ($j = 0; $j < 8; $j++) {
                if (($c & 1) != 0) {
                    $c = $polynomial ^ ($c >> 1);
                } else {
                    $c = $c >> 1;
                }
            }
            $table[$i] = $c;
        }

        return $table;
    }

    /**
     * Check if a purchase should be allowed to proceed even if hash exists
     * Allows PAYEE purchases with no purchase items to be updated
     */
    /**
     * UN ACHAT ABANDONNÉ À MI-CHEMIN DOIT POUVOIR ÊTRE RENVOYÉ.
     *
     * La clé hash: est posée AVANT le traitement et n'expire pas. Quand la 1re
     * requête meurt après l'en-tête de l'achat mais avant ses sacs (FPM la tue à
     * 300 s — 489 achats à 0 kg le 10/11/2026, écritures SQL figées), chaque
     * renvoi du terminal prenait 429 et l'achat restait vide à jamais.
     *
     * On laisse passer le renvoi si l'en-tête du même id terminal existe SANS
     * aucun sac et date de plus de 7 min : la 1re requête est alors forcément
     * morte (request_terminate_timeout = 300 s ; created_at est tronqué à la
     * minute). Avant ce délai elle peut être encore en cours, et la laisser
     * passer doublerait les sacs.
     */
    private function isAbandonedPurchase(Request $request): bool
    {
        $id = $request->input('id');
        if (empty($id)) {
            return false;
        }

        return Purchase::where('reference_synchro', $id)
            ->where('created_at', '<=', Carbon::now()->subMinutes(7))
            ->whereDoesntHave('purchaseItems')
            ->exists();
    }

    private function shouldAllowPurchaseUpdate(Request $request)
    {
        $userId = $request->input('user_id');
        if (is_null($userId)) {
            $userId = auth()->user()->id ?? null;
        }
        
        $farmerId = $request->input('farmer_id');
        
        if (!$userId || !$farmerId) {
            return false;
        }

        // Find existing purchase with PAYEE status and no purchase items
        $existingPurchase = Purchase::where('user_id', $userId)
            ->where('farmer_id', $farmerId)
            ->where('status', 'PAYEE')
            ->whereDoesntHave('purchaseItems')
            ->first();

        if ($existingPurchase) {
            // Log::info("Found PAYEE purchase with no items, allowing update. Purchase ID: " . $existingPurchase->id);
            return true;
        }

        return false;
    }
}