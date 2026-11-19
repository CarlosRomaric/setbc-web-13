<?php

namespace App\Http\Controllers\API;

use App\Models\User;
use App\Models\Farmer;
use App\Jobs\SendSmsJob;
use App\Models\Delegation;
use App\Jobs\FarmerSyncJob;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use App\Http\Resources\FarmerResource;
use App\Services\Farmer\PreEnregistrementsEnAttente;
use Illuminate\Support\Facades\Validator;

class FarmerController extends Controller
{
    /**
     * Nombre maximum de valeurs dans un « whereIn ».
     *
     * SQL Server (QA/PROD) refuse toute requête de plus de 2100 paramètres ;
     * MySQL (local) n'a pas cette limite, donc le défaut ne se voit qu'en recette.
     * 1000 laisse de la marge pour les autres paramètres de la requête.
     */
    private const WHERE_IN_CHUNK = 1000;

    /**
     * Règles de validation d'UN producteur du lot envoyé par le mobile.
     *
     * Toute clé lue plus loin DOIT figurer ici : on ne travaille ensuite que sur
     * $validator->validated(), qui ne garde que les clés listées. Avant, birthday
     * et birth_place étaient lus sans être validés : leur absence provoquait une
     * erreur PHP qui annulait le lot entier.
     *
     * birthday reste une simple chaîne : le format envoyé par le mobile n'est pas
     * documenté, imposer « Y-m-d » risquerait de rejeter des producteurs acceptés
     * jusqu'ici.
     */
    private const FARMER_RULES = [
        'identifier' => 'required|string',
        'lastname' => 'required|string',
        'firstname' => 'required|string',
        'phone' => 'required|string|min:10|max:10',
        'other_phone' => 'nullable|string|min:10|max:10',
        'residence' => 'required|string',
        'sub_prefecture' => 'nullable|string',
        'numPieceIdentite' => 'nullable|string|max:255',
        'birthday' => 'nullable|string|max:20',
        'birth_place' => 'nullable|string|max:255',
    ];

    /**
     * Champs facultatifs qu'une mise à jour ne modifie QUE si le mobile les envoie.
     * Sans ce filtre, un mobile qui omet la date de naissance effacerait celle
     * déjà connue (on écrirait NULL par-dessus).
     */
    private const OPTIONAL_UPDATE_FIELDS = ['numPieceIdentite', 'birthday', 'birth_place'];

    /**
     * FarmerController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    public function index(Request $request)
    {
        $farmers = Farmer::query()
            ->orderBy('lastname')
            ->orderBy('firstname')
            ->where(
                'departement',
                '=',
                $request->user()->departement
            )
            ->where(DB::raw("substring(phone,1, 2)"), '!=', '99')
            ->paginate($request->get('perPage', 100));

        return FarmerResource::collection($farmers)
            ->additional([
                'success' => true,
                'message' => 'Returned farmers list.'
            ]);
    }

    public function cards(Request $request)
    {
        $identifier = $request->input('identifier');
        $active = $request->input('active'); // Default to false if not provided

        $farmer = Farmer::where('identifier', $identifier)->first();

        if (!is_null($farmer)) {


            if ($active == false) {
                if (strpos($farmer->phone, '99') === 0) {
                    return response()->json([
                        'code' => 200,
                        'message' => 'Farmer is already blocked'
                    ]);
                }
                // Add '99' prefix to phone number
                $farmer->phone = '99' . $farmer->phone;
                $farmer->save();
                return response()->json([
                    'code' => 200,
                    'message' => 'Farmer was deactivated'
                ]);
            } else {

                // Remove '99' prefix if it exists
                $farmer->phone = ltrim($farmer->phone, '99');
                $farmer->save();
                return response()->json([
                    'code' => 200,
                    'message' => 'Farmer was activated'
                ]);
            }
        } else {
            return response()->json([
                'code' => 404,
                'message' => 'Farmer not found'
            ], 404);
        }
    }


    public function findByIdentifier(Request $request, $identifier)
    {
        $farmer = Farmer::query()
            ->where('phone', '=', $identifier)
            ->orWhere('identifier', '=', $identifier)
            ->where(
                'departement',
                '=',
                $request->user()->departement
            )
            ->where(DB::raw("substring(phone,1, 2)"), '!=', '99')
            ->first();

        return (new FarmerResource($farmer))
            ->additional([
                'success' => true,
                'message' => 'Farmer information returned successfully.',
            ]);
    }

    /**
     * Synchronise les producteurs pré-enregistrés par un délégué sur le mobile.
     *
     * Le lot est traité producteur par producteur : un producteur invalide, en
     * doublon ou appartenant à une autre coopérative est écarté et signalé dans
     * la réponse, SANS faire échouer les autres. Seule une erreur base de données
     * annule le lot entier (transaction).
     *
     * Couvert par tests/Feature/Api/FarmerSyncIntegriteTest.php et
     * tests/Feature/Api/FarmerSyncDelegationTest.php.
     */
    public function syncFarmer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'farmers' => 'required|array',
            // L'application mobile envoie encore user_id. Il ne sert plus qu'à un
            // contrôle de cohérence avec le jeton (voir juste en dessous).
            'user_id' => 'nullable',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        // Le délégué est celui du JETON (middleware auth:api), jamais celui du corps
        // de la requête. Avant, on lisait user_id : n'importe quel délégué connecté
        // pouvait créer ou rattacher des producteurs à la coopérative d'un autre.
        $user = $request->user();

        if ($request->filled('user_id') && (string) $request->input('user_id') !== (string) $user->id) {
            Log::warning('farmers-synchronisation : user_id différent du délégué connecté', [
                'connected_user_id' => $user->id,
                'sent_user_id' => $request->input('user_id'),
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Vous ne pouvez synchroniser que vos propres producteurs',
            ], 403);
        }

        $user->loadMissing('agribusiness');

        if (!$user->agribusiness_id || !$user->departement || !optional($user->agribusiness)->delegation_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'User missing required information'
            ], 400);
        }

        // Validation producteur par producteur : un producteur invalide est mis de
        // côté et renvoyé au mobile, les autres continuent.
        $validFarmers = [];
        $invalidFarmers = [];
        $seenIdentifiers = [];

        foreach ($request->input('farmers') as $index => $farmerData) {
            if (!is_array($farmerData)) {
                $invalidFarmers[] = [
                    'index' => $index,
                    'identifier' => 'unknown',
                    'errors' => ['farmer' => ['Format de producteur invalide']],
                ];
                continue;
            }

            $farmerValidator = Validator::make($farmerData, self::FARMER_RULES);

            if ($farmerValidator->fails()) {
                $invalidFarmers[] = [
                    'index' => $index,
                    'identifier' => $farmerData['identifier'] ?? 'unknown',
                    'errors' => $farmerValidator->errors()->toArray()
                ];
                continue;
            }

            // Le même identifiant deux fois dans un lot donnerait deux INSERT sur la
            // même clé primaire (farmers.id = identifier) : erreur SQL et lot entier
            // annulé. On garde la première occurrence et on signale la suivante.
            if (isset($seenIdentifiers[$farmerData['identifier']])) {
                $invalidFarmers[] = [
                    'index' => $index,
                    'identifier' => $farmerData['identifier'],
                    'errors' => ['identifier' => ['Identifiant déjà présent plus haut dans le lot']],
                ];
                continue;
            }

            $seenIdentifiers[$farmerData['identifier']] = true;
            $validFarmers[] = $farmerValidator->validated();
        }

        $farmers = $validFarmers;
        $delegation = Delegation::where('id', $user->agribusiness->delegation_id)->first();

        // La DR se lit ici, jamais dans farmers.delegation : sans elle on refusait déjà (agribusiness sans
        // delegation_id), on refuse de même quand l'id ne correspond à aucune DR du référentiel, plutôt
        // que d'écrire une DR vide sur chaque producteur synchronisé.
        if (!$delegation) {
            return response()->json([
                'status' => 'error',
                'message' => 'La cooperative de l utilisateur n est rattachee a aucune delegation regionale',
            ], 400);
        }

        // Tout ce dont la boucle a besoin est chargé ici, en quelques requêtes,
        // pour éviter une requête par producteur (N+1).
        $existingFarmers = $this->getExistingFarmersByIdentifier(array_column($farmers, 'identifier'));
        $phoneOwners = $this->getPhoneOwners($farmers);

        // Contrôle des numéros dans PUSH : désactivé pour la performance. La méthode
        // batchCheckCustomerExistsPush() est conservée plus bas pour le réactiver.

        $newFarmers = [];
        $toInsert = [];
        $toUpdate = [];
        $syncRecords = [];
        $duplicateFarmers = [];
        $conflictFarmers = [];

        // numéro => identifier du producteur du lot qui l'a déjà pris. Sert à
        // détecter deux producteurs du MÊME lot qui partagent un numéro.
        $numbersTakenInBatch = [];

        foreach ($farmers as $farmerData) {
            // Sanitize UTF-8 encoding for all string fields
            foreach ($farmerData as $key => $value) {
                if (is_string($value)) {
                    // Fix UTF-8 encoding while preserving French characters
                    $farmerData[$key] = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                }
            }

            $identifier = $farmerData['identifier'];
            $currentNumbers = array_values(array_filter([
                $farmerData['phone'],
                $farmerData['other_phone'] ?? null
            ]));

            // Un numéro est en double s'il appartient à un AUTRE producteur, en base
            // ou plus haut dans le lot. Avant, on comparait à tous les numéros de la
            // base, y compris ceux du producteur lui-même : un producteur connu,
            // re-synchronisé avec son propre numéro, était pris pour son propre
            // doublon, et sa mise à jour n'arrivait jamais.
            $duplicateNumbers = array_values(array_filter($currentNumbers, function ($number) use ($phoneOwners, $numbersTakenInBatch, $identifier) {
                $otherOwnersInDb = array_diff(array_keys($phoneOwners[$number] ?? []), [$identifier]);
                $takenByOtherInBatch = isset($numbersTakenInBatch[$number]) && $numbersTakenInBatch[$number] !== $identifier;

                return count($otherOwnersInDb) > 0 || $takenByOtherInBatch;
            }));

            if (count($duplicateNumbers) > 0) {
                $duplicateFarmers[] = [
                    'identifier' => $identifier,
                    'name' => $farmerData['firstname'] . ' ' . $farmerData['lastname'],
                    'phone' => $farmerData['phone'],
                    'other_phone' => $farmerData['other_phone'] ?? null,
                    'duplicate_numbers' => $duplicateNumbers
                ];

                // ⚠️ Clé relue par PurchaseController::storeFromSms : quand le mobile
                // envoie un achat pour ce producteur écarté, on retrouve le producteur
                // existant grâce à son numéro. Ne pas supprimer, ne pas mettre de TTL.
                try {
                    \Illuminate\Support\Facades\Redis::set("Farmer:sync:{$identifier}", $farmerData['phone']);
                } catch (\Exception $e) {
                    // Redis indisponible : la synchro ne doit pas échouer pour autant.
                }
                Log::warning("Numéro en double détecté pour le producteur: " . $identifier);
                continue;
            }

            $existingFarmer = $existingFarmers->get($identifier);

            if ($existingFarmer) {
                // Un producteur déjà rattaché à une AUTRE coopérative n'est jamais
                // modifié par cette synchro. Avant, la mise à jour écrasait sa
                // coopérative, sa DR et son département : un délégué pouvait
                // s'approprier les producteurs d'une autre coopérative.
                // Un producteur sans coopérative (agribusiness_id vide) peut, lui,
                // être rattaché, comme avant.
                if (!empty($existingFarmer->agribusiness_id)
                    && (string) $existingFarmer->agribusiness_id !== (string) $user->agribusiness_id) {
                    $conflictFarmers[] = [
                        'identifier' => $identifier,
                        'name' => $farmerData['firstname'] . ' ' . $farmerData['lastname'],
                        'reason' => 'Producteur rattaché à une autre coopérative',
                    ];
                    Log::warning('farmers-synchronisation : producteur d\'une autre coopérative ignoré', [
                        'identifier' => $identifier,
                        'user_id' => $user->id,
                    ]);
                    continue;
                }

                // Clé relue par PurchaseController::storeFromSms (voir plus haut).
                try {
                    \Illuminate\Support\Facades\Redis::set("Farmer:sync:{$existingFarmer->id}", $farmerData['phone']);
                } catch (\Exception $e) {
                    // Redis indisponible : la synchro ne doit pas échouer pour autant.
                }

                // Le KYC n'est PAS touché : avant, il était remis à « -2 »
                // (pré-enregistré), ce qui annulait un KYC déjà validé.
                $updateData = [
                    'lastname' => $farmerData['lastname'],
                    'firstname' => $farmerData['firstname'],
                    'phone' => $farmerData['phone'],
                    'other_phone' => $farmerData['other_phone'] ?? null,
                    'residence' => $farmerData['residence'],
                    'sub_prefecture' => $farmerData['sub_prefecture'] ?? null,
                    'departement' => $user->departement,
                    'delegation' => $delegation->delegation_name,
                    'agribusiness_id' => $user->agribusiness_id,
                    'updated_at' => now(),
                ];

                foreach (self::OPTIONAL_UPDATE_FIELDS as $field) {
                    if (array_key_exists($field, $farmerData)) {
                        $updateData[$field] = $farmerData[$field];
                    }
                }

                $toUpdate[$existingFarmer->id] = $updateData;
                $syncRecords[] = $this->syncRecord($user, $existingFarmer->id, 'updated');
            } else {
                $farmer = [
                    'id' => $identifier,
                    'identifier' => $identifier,
                    'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
                    'lastname' => $farmerData['lastname'],
                    'firstname' => $farmerData['firstname'],
                    'phone' => $farmerData['phone'],
                    'other_phone' => $farmerData['other_phone'] ?? null,
                    'residence' => $farmerData['residence'],
                    'sub_prefecture' => $farmerData['sub_prefecture'] ?? null,
                    'birthday' => $farmerData['birthday'] ?? null,
                    'birth_place' => $farmerData['birth_place'] ?? null,
                    'departement' => $user->departement,
                    'delegation' => $delegation->delegation_name,
                    'agribusiness_id' => $user->agribusiness_id,
                    'kyc' => "-2",
                    'created_at' => now(),
                    'updated_at' => now(),
                ];

                $toInsert[] = $farmer;
                $newFarmers[] = $farmer;
                $syncRecords[] = $this->syncRecord($user, $identifier, 'created');
            }

            foreach ($currentNumbers as $number) {
                $numbersTakenInBatch[$number] = $identifier;
            }
        }

        // Producteurs NOUVEAUX écartés parce que la coopérative n'a plus de place
        // de pré-enregistrement (rempli dans la transaction ci-dessous).
        $quotaFarmers = [];
        // Places restantes APRÈS cette synchro, renvoyées au mobile.
        $remainingAfter = null;

        try {
            DB::transaction(function () use (&$toInsert, &$newFarmers, &$syncRecords, &$quotaFarmers, &$remainingAfter, $toUpdate, $user) {
                // ============================================================
                //  LIMITE : config('cooperatives.prefarmer_limit') (10)
                // ============================================================
                // La limite vaut pour la COOPÉRATIVE : tous ses délégués
                // partagent les mêmes places. Places restantes = limite − nombre
                // de pré-enregistrés (kyc '-2') déjà en base. Total ≥ limite :
                // aucun nouveau. La mise à jour d'un producteur connu ne
                // compte pas.
                //
                // Compté DANS la transaction, ligne de la coopérative
                // verrouillée : sans verrou, deux délégués qui synchronisent en
                // même temps compteraient tous les deux « 8 sur 10 » et en
                // créeraient 4. Le verrou fait attendre le second jusqu'au
                // commit du premier ; il recompte alors avec les producteurs
                // que le premier vient d'insérer.
                $remaining = $this->lockRemainingPreRegistrations((string) $user->agribusiness_id);

                if (count($toInsert) > $remaining) {
                    // On garde les premiers du lot, dans l'ordre envoyé par le
                    // mobile, et on renvoie les suivants.
                    $refused = array_slice($toInsert, $remaining);
                    $toInsert = array_slice($toInsert, 0, $remaining);
                    $newFarmers = $toInsert;

                    $refusedIds = [];
                    foreach ($refused as $farmer) {
                        $refusedIds[$farmer['id']] = true;
                        // Refusé à la création, pas à l'achat : sa fiche est
                        // gardée pour être créée à son premier achat.
                        app(PreEnregistrementsEnAttente::class)->retenir($farmer);
                        $quotaFarmers[] = [
                            'identifier' => $farmer['identifier'],
                            'name' => $farmer['firstname'] . ' ' . $farmer['lastname'],
                            'reason' => 'La coopérative n\'a plus de place de pré-enregistrement',
                        ];
                    }

                    // Pas de trace « created » pour un producteur qui n'est pas créé.
                    $syncRecords = array_values(array_filter($syncRecords, function ($record) use ($refusedIds) {
                        return !($record['action'] === 'created' && isset($refusedIds[$record['farmer_id']]));
                    }));

                    Log::warning('farmers-synchronisation : quota de pré-enregistrés épuisé', [
                        'agribusiness_id' => $user->agribusiness_id,
                        'user_id' => $user->id,
                        'refused' => array_keys($refusedIds),
                    ]);
                }

                // Rien à décrémenter : les producteurs insérés juste en dessous
                // SONT le nouveau total. Si l'insertion échoue, ils disparaissent
                // avec le rollback et les places restent libres.
                $remainingAfter = $remaining - count($toInsert);

                // 17 colonnes par producteur : 100 × 17 = 1700 paramètres, sous la
                // limite SQL Server de 2100.
                foreach (array_chunk($toInsert, 100) as $chunk) {
                    Farmer::insert($chunk);
                }

                // Une requête par producteur : SQL Server n'a pas de « UPDATE en masse »
                // portable avec des valeurs différentes par ligne.
                foreach ($toUpdate as $id => $data) {
                    Farmer::where('id', $id)->update($data);
                }

                // farmer_syncs porte un index unique (user_id, farmer_id, action).
                // Un simple INSERT échouait dès la 2e mise à jour du même producteur
                // par le même délégué, et annulait tout le lot. upsert() rafraîchit
                // la ligne existante à la place (MERGE sur SQL Server).
                // 7 colonnes par ligne : 250 × 7 = 1750 paramètres.
                foreach (array_chunk($syncRecords, 250) as $chunk) {
                    DB::table('farmer_syncs')->upsert($chunk, ['user_id', 'farmer_id', 'action'], ['synced_at', 'updated_at']);
                }
            });
        } catch (\Throwable $e) {
            // Le détail technique (classe, fichier, ligne, message SQL) va dans le
            // journal, jamais dans la réponse : il révélerait la structure du serveur.
            // La référence permet de retrouver l'entrée du journal depuis le mobile.
            $reference = (string) Str::uuid();

            Log::error("Error syncing farmers", [
                'reference' => $reference,
                'class' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Une erreur est survenue lors de la synchronisation',
                'reference' => $reference,
            ], 500);
        }

        // Les SMS partent APRÈS la validation de la transaction. Avant, ils étaient
        // mis en file avant le commit : si l'écriture échouait, le producteur
        // recevait « enregistrement effectué » pour un enregistrement inexistant.
        $this->sendRegistrationSms($newFarmers, $user);

        // Sanitize duplicate farmers data to prevent JSON encoding errors
        $sanitizedDuplicates = array_map(function($dup) {
            return array_map(function($val) {
                if (is_string($val)) {
                    // Remove any invalid UTF-8 characters
                    $clean = @iconv('UTF-8', 'UTF-8//IGNORE', $val);
                    return $clean !== false ? $clean : '';
                }
                return $val;
            }, $dup);
        }, $duplicateFarmers);

        $response = [
            'status' => 'success',
            'message' => 'Synchronisation terminée avec succès',
            'data' => [
                'created' => count($toInsert),
                'updated' => count($toUpdate),
                'duplicates' => $sanitizedDuplicates,
                'duplicates_count' => count($duplicateFarmers),
                'invalid' => $invalidFarmers,
                'invalid_count' => count($invalidFarmers),
                'conflicts' => $conflictFarmers,
                'conflicts_count' => count($conflictFarmers),
                'quota_exceeded' => $quotaFarmers,
                'quota_exceeded_count' => count($quotaFarmers),
                // Places de pré-enregistrement qu'il reste à la coopérative.
                'count_prefarmers' => $remainingAfter,
            ]
        ];

        // Si des producteurs ont été écartés, on change le statut en "partial_success"
        $messages = [];
        if (count($duplicateFarmers) > 0) {
            $messages[] = count($duplicateFarmers) . ' numéros en double';
        }
        if (count($invalidFarmers) > 0) {
            $messages[] = count($invalidFarmers) . ' enregistrements invalides';
        }
        if (count($conflictFarmers) > 0) {
            $messages[] = count($conflictFarmers) . ' producteurs d\'une autre coopérative';
        }
        if (count($quotaFarmers) > 0) {
            $messages[] = count($quotaFarmers) . ' producteurs refusés (plus de place de pré-enregistrement pour la coopérative)';
        }
        if (count($messages) > 0) {
            $response['status'] = 'partial_success';
            $response['message'] = 'Synchronisation terminée avec ' . implode(' et ', $messages);
        }

        // Final JSON encoding safety check
        return response()->json($response, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
    }

    /**
     * GET /api/v1/farmers/pre-registrations
     *
     * Pour la coopérative du délégué CONNECTÉ (jeton, jamais un paramètre) :
     *  - total_prefarmers : ses producteurs pré-enregistrés (kyc '-2') ;
     *  - limit_prefarmers : la limite (config cooperatives.prefarmer_limit) ;
     *  - count_prefarmers : les places restantes, limite − total, jamais < 0.
     *
     * Le mobile l'appelle pour afficher le restant avant d'enregistrer.
     * Couvert par tests/Feature/Api/FarmerPreRegistrationQuotaTest.php.
     */
    public function preRegistrationQuota(Request $request)
    {
        $user = $request->user();

        if (!$user->agribusiness_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'Votre compte n\'est rattaché à aucune coopérative',
            ], 400);
        }

        if (!DB::table('agribusinesses')->where('id', $user->agribusiness_id)->exists()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Coopérative introuvable',
            ], 404);
        }

        $total = $this->countPreRegistered((string) $user->agribusiness_id);
        $limit = $this->preRegistrationLimit();

        return response()->json([
            'status' => 'success',
            'message' => 'Quota de pré-enregistrement de la coopérative',
            'data' => [
                'agribusiness_id' => trim((string) $user->agribusiness_id),
                'total_prefarmers' => $total,
                'limit_prefarmers' => $limit,
                'count_prefarmers' => max(0, $limit - $total),
            ],
        ]);
    }

    /**
     * Places de pré-enregistrement restantes de la coopérative :
     * limite − pré-enregistrés déjà en base, jamais négatif (une coopérative
     * qui avait déjà plus que la limite avant sa mise en place a 0 place).
     *
     * On VERROUILLE d'abord la ligne de la coopérative jusqu'au commit : c'est
     * elle qui sert de « jeton » pour sérialiser les synchros de ses délégués
     * (compter des farmers ne pose pas de verrou utile). lockForUpdate() donne
     * « FOR UPDATE » sur MySQL et « WITH (ROWLOCK, UPDLOCK, HOLDLOCK) » sur
     * SQL Server.
     *
     * ⚠️ À appeler DANS une transaction, sinon le verrou est relâché aussitôt.
     */
    private function lockRemainingPreRegistrations(string $agribusinessId): int
    {
        DB::table('agribusinesses')
            ->where('id', $agribusinessId)
            ->lockForUpdate()
            ->value('id');

        return max(0, $this->preRegistrationLimit() - $this->countPreRegistered($agribusinessId));
    }

    /** Producteurs pré-enregistrés (kyc '-2') de la coopérative. */
    private function countPreRegistered(string $agribusinessId): int
    {
        // ⚠️ kyc est du TEXTE en prod : comparé en chaîne.
        return Farmer::where('agribusiness_id', $agribusinessId)
            ->where('kyc', '=', Farmer::KYC_PRE_ENREGISTRE)
            ->count();
    }

    /** Limite de pré-enregistrés par coopérative (config/cooperatives.php). */
    private function preRegistrationLimit(): int
    {
        return (int) config('cooperatives.prefarmer_limit', 10);
    }

    /**
     * Une ligne de trace farmer_syncs (qui a synchronisé quel producteur, et comment).
     */
    private function syncRecord(User $user, string $farmerId, string $action): array
    {
        return [
            'id' => (string) Str::uuid(),
            'user_id' => $user->id,
            'farmer_id' => $farmerId,
            'action' => $action,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /**
     * Les producteurs déjà en base, indexés par identifier.
     *
     * Découpé par lots de WHERE_IN_CHUNK : un seul whereIn sur un gros lot
     * dépasserait la limite de 2100 paramètres de SQL Server.
     */
    protected function getExistingFarmersByIdentifier(array $identifiers)
    {
        $farmers = collect();

        foreach (array_chunk($identifiers, self::WHERE_IN_CHUNK) as $chunk) {
            $farmers = $farmers->concat(
                Farmer::whereIn('identifier', $chunk)->get(['id', 'identifier', 'agribusiness_id'])
            );
        }

        return $farmers->keyBy('identifier');
    }

    /**
     * Pour chaque numéro du lot déjà présent en base : les producteurs qui le portent.
     *
     * Renvoie [numéro => [identifier => true, ...]]. On garde le PROPRIÉTAIRE de
     * chaque numéro (et pas seulement la liste des numéros) pour distinguer « ce
     * numéro est à un autre producteur » de « ce numéro est déjà le mien ».
     *
     * Deux requêtes (phone, puis other_phone) plutôt qu'un « OR » : chacune reste
     * sous la limite SQL Server de 2100 paramètres et utilise son propre index.
     */
    protected function getPhoneOwners(array $farmers): array
    {
        $allPhones = array_values(array_unique(array_merge(
            array_column($farmers, 'phone'),
            array_filter(array_column($farmers, 'other_phone'))
        )));

        $owners = [];

        foreach (array_chunk($allPhones, self::WHERE_IN_CHUNK) as $chunk) {
            foreach (['phone', 'other_phone'] as $column) {
                $rows = DB::table('farmers')
                    ->whereIn($column, $chunk)
                    ->get(['identifier', 'phone', 'other_phone']);

                foreach ($rows as $row) {
                    foreach ([$row->phone, $row->other_phone] as $number) {
                        if ($number !== null && $number !== '') {
                            $owners[$number][$row->identifier] = true;
                        }
                    }
                }
            }
        }

        return $owners;
    }

    protected function sendRegistrationSms(array $newFarmers, User $user)
    {
        foreach ($newFarmers as $farmer) {
            try {
                $numbers = array_map(
                    fn($n) => preg_replace('/[^0-9]/', '', $n),
                    array_filter([$farmer['phone'], $farmer['other_phone'] ?? null])
                );

                $content = "Bonjour {$farmer['firstname']}, votre enregistrement a été effectué avec succès. " .
                    "Coopérative: {$user->agribusiness->name}\n" .
                    "Délégué: {$user->firstname} {$user->lastname}\n" .
                    "Matricule: {$farmer['identifier']}\n";

                // Si vous voulez toujours envoyer les SMS via un job
                SendSmsJob::dispatch($numbers, $content)->onQueue('sms');

                // Ou si vous voulez envoyer directement (attention aux temps de réponse)
                // $this->sendSms($numbers, $content);
            } catch (\Exception $e) {
                Log::error("SMS sending failed for {$farmer['phone']}: " . $e->getMessage());
            }
        }
    }

    /**
     * Batch check if phone numbers exist in PUSH system
     * Returns array of phone numbers that exist
     */
    protected function batchCheckCustomerExistsPush(array $phoneNumbers): array
    {
        if (empty($phoneNumbers)) {
            return [];
        }

        // Clean phone numbers
        $cleanNumbers = array_map(fn($n) => str_replace(" ", "", $n), $phoneNumbers);
        $existingNumbers = [];

        // Check in AgribusinessSign (both phone and phone_pca)
        $existingNumbers = array_merge(
            $existingNumbers,
            DB::table('agribusiness_signs')
                ->whereIn('phone', $cleanNumbers)
                ->pluck('phone')
                ->toArray(),
            DB::table('agribusiness_signs')
                ->whereIn('phone_pca', $cleanNumbers)
                ->pluck('phone_pca')
                ->toArray()
        );

        // Check in DelegueSave
        $existingNumbers = array_merge(
            $existingNumbers,
            DB::table('delegue_saves')
                ->whereIn('phone', $cleanNumbers)
                ->pluck('phone')
                ->toArray()
        );

        // Check in Agribusiness
        $existingNumbers = array_merge(
            $existingNumbers,
            DB::table('agribusinesses')
                ->whereIn('phone', $cleanNumbers)
                ->pluck('phone')
                ->toArray()
        );

        // Check in Users
        $existingNumbers = array_merge(
            $existingNumbers,
            DB::table('users')
                ->whereIn('phone', $cleanNumbers)
                ->pluck('phone')
                ->toArray()
        );

        // Return unique phone numbers that exist
        return array_unique(array_filter($existingNumbers));
    }
}
