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
use Illuminate\Support\Facades\Validator;

class FarmerController extends Controller
{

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


    // public function syncFarmer(Request $request)
    // {
    //     // dd($request->all());
    //     $validator = Validator::make($request->all(), [
    //         'farmers' => 'required|array',
    //         'farmers.*.identifier' => 'required|string',
    //         'farmers.*.lastname' => 'required|string',
    //         'farmers.*.firstname' => 'required|string',
    //         'farmers.*.phone' => 'required|string|min:10|max:10',
    //         'farmers.*.other_phone' => 'nullable|string|min:10|max:10',
    //         'farmers.*.residence' => 'required|string',
    //         'user_id' => 'required|exists:users,id',
    //     ]);

    //     if ($validator->fails()) {
    //         return response()->json([
    //             'status' => 'error',
    //             'errors' => $validator->errors()
    //         ], 422);
    //     }

    //     $user = User::where('id', $request->input('user_id'))
    //         ->with('agribusiness')
    //         ->first();
    //     //dd($user->agribusiness_id, $user->departement, $user->agribusiness->delegation_id);
    //     if (!$user->agribusiness_id || !$user->departement || !$user->agribusiness->delegation_id) {
    //         return response()->json([
    //             'status' => 'error',
    //             'message' => 'User missing required information'
    //         ], 400);
    //     }

    //     //dd($request->input('farmers'), $user);

    //     FarmerSyncJob::dispatch($request->input('farmers'), $user);

    //     return response()->json([
    //         'status' => 'queued',
    //         'message' => 'Synchronisation en arrière-plan. Les données seront traitées très bientôt.'
    //     ]);
    // }

    public function syncFarmer(Request $request)
    {
        // Validate only the base request structure and user_id
        $validator = Validator::make($request->all(), [
            'farmers' => 'required|array',
            'user_id' => 'required|exists:users,id',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::where('id', $request->input('user_id'))
            ->with('agribusiness')
            ->first();

        if (!$user->agribusiness_id || !$user->departement || !$user->agribusiness->delegation_id) {
            return response()->json([
                'status' => 'error',
                'message' => 'User missing required information'
            ], 400);
        }

        // Validate and filter farmers individually
        $validFarmers = [];
        $invalidFarmers = [];

        foreach ($request->input('farmers') as $index => $farmerData) {
            $farmerValidator = Validator::make($farmerData, [
                'identifier' => 'required|string',
                'lastname' => 'required|string',
                'firstname' => 'required|string',
                'phone' => 'required|string|min:10|max:10',
                'other_phone' => 'nullable|string|min:10|max:10',
                'residence' => 'required|string',
            ]);

            if ($farmerValidator->fails()) {
                $invalidFarmers[] = [
                    'index' => $index,
                    'identifier' => $farmerData['identifier'] ?? 'unknown',
                    'errors' => $farmerValidator->errors()->toArray()
                ];
            } else {
                $validFarmers[] = $farmerData;
            }
        }

        $farmers = $validFarmers;
        $existingPhoneNumbers = $this->getAllExistingPhoneNumbers($farmers);
        $farmers = $request->input('farmers');
        $delegation = Delegation::where('id', $user->agribusiness->delegation_id)->first();

        $newFarmers = [];
        $processedCount = 0;
        $updatedCount = 0;
        $duplicateFarmers = [];
        $errorFarmers = [];

        // Get all existing phone numbers in the system
        $allExistingPhoneNumbers = Farmer::all()
            ->flatMap(fn($farmer) => [
                $farmer->phone,
                $farmer->other_phone
            ])
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        // Process each farmer individually
        foreach ($farmers as $farmerData) {
            try {
                DB::beginTransaction();

            // Load all existing farmers at once to prevent N+1 queries
            $identifiers = array_column($farmers, 'identifier');
            $existingFarmers = Farmer::whereIn('identifier', $identifiers)
                ->get()
                ->keyBy('identifier');

            // Batch check all phone numbers in PUSH to avoid N queries
            $allPhonesToCheck = [];
            foreach ($farmers as $farmerData) {
                $allPhonesToCheck[] = $farmerData['phone'];
                if (!empty($farmerData['other_phone'])) {
                    $allPhonesToCheck[] = $farmerData['other_phone'];
                }
            }
            // $existingInPush = $this->batchCheckCustomerExistsPush($allPhonesToCheck);
            $existingInPush = []; // Temporarily disable PUSH check for performance

            foreach ($farmers as $farmerData) {
                // Sanitize UTF-8 encoding for all string fields
                foreach ($farmerData as $key => $value) {
                    if (is_string($value)) {
                        // Fix UTF-8 encoding while preserving French characters
                        $farmerData[$key] = mb_convert_encoding($value, 'UTF-8', 'UTF-8');
                    }
                }

                $currentNumbers = array_filter([
                    $farmerData['phone'],
                    $farmerData['other_phone'] ?? null
                ]);

                // Vérification des numéros en double avec les numéros existants dans la base
                $duplicateNumbers = array_intersect($allExistingPhoneNumbers, $currentNumbers);
                $hasDuplicates = count($duplicateNumbers) > 0;

                if ($hasDuplicates) {
                    $duplicateFarmers[] = [
                        'identifier' => $farmerData['identifier'],
                        'name' => $farmerData['firstname'] . ' ' . $farmerData['lastname'],
                        'phone' => $farmerData['phone'],
                        'other_phone' => $farmerData['other_phone'] ?? null,
                        'duplicate_numbers' => array_values($duplicateNumbers)
                    ];

                    try {
                        $redisKey = "Farmer:sync:{$farmerData['identifier']}";
                        \Illuminate\Support\Facades\Redis::set($redisKey, $farmerData['phone']);
                        Log::warning("Numéro en double détecté pour le producteur: " . $farmerData['identifier']);
                    } catch (\Exception $e) {
                        // Ignore Redis/logging errors
                    }
                    $redisKey = "Farmer:sync:{$farmerData['identifier']}";
                    \Illuminate\Support\Facades\Redis::set($redisKey, $farmerData['phone']);

                    Log::warning("Numéro en double détecté pour le producteur: " . $farmerData['identifier']);

                    DB::commit();
                    continue;
                }

                $existingFarmer = $existingFarmers->get($farmerData['identifier']);

                // Verifier si les numeros existent deja dans PUSH (using batch results)
                // Vérifier si les numéros existent déjà dans PUSH (using batch results)
                $comment = '';
                if (in_array($farmerData['phone'], $existingInPush)) {
                    $comment .= 'Le numero de telephone principal existe deja dans PUSH. ';
                    $comment .= 'Le numéro de téléphone principal existe déjà dans PUSH. ';
                }
                if (!empty($farmerData['other_phone']) && in_array($farmerData['other_phone'], $existingInPush)) {
                    $comment .= 'Le numero de telephone secondaire existe deja dans PUSH. ';
                    $comment .= 'Le numéro de téléphone secondaire existe déjà dans PUSH. ';
                }

                if ($existingFarmer) {
                    // Track the duplicate farmer in Redis
                    $redisKey = "Farmer:sync:{$existingFarmer->id}";
                    \Illuminate\Support\Facades\Redis::set($redisKey, $farmerData['phone']);

                    $updateData = [
                        'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
                        'lastname' => $farmerData['lastname'],
                        'firstname' => $farmerData['firstname'],
                        'phone' => $farmerData['phone'],
                        'other_phone' => $farmerData['other_phone'] ?? null,
                        'residence' => $farmerData['residence'],
                        'departement' => $user->departement,
                        'delegation' => $delegation?->delegation_name ?? '',
                        'agribusiness_id' => $user->agribusiness_id,
                        'birth_place' => $farmerData['birth_place'],
                        'birthday' => $farmerData['birthday'],
                        'kyc' => "-2",
                        'updated_at' => now(),
                    ];

                    // Ajouter le commentaire s'il y a des numéros existants dans PUSH
                    if (!empty($comment)) {
                        $updateData['comment'] = $comment;
                    }

                    // Update the existing farmer
                    $existingFarmer->update($updateData);

                    // Log sync operation
                    DB::table('farmer_syncs')->insert([
                        'id' => Str::uuid(),
                        'user_id' => $user->id,
                        'farmer_id' => $existingFarmer->id,
                        'action' => 'updated',
                        'synced_at' => now()
                    ]);

                    $updatedCount++;
                } else {
                    $farmer = [
                        'id' => $farmerData['identifier'],
                        'identifier' => $farmerData['identifier'],
                        'numPieceIdentite' => $farmerData['numPieceIdentite'] ?? null,
                        'lastname' => $farmerData['lastname'],
                        'firstname' => $farmerData['firstname'],
                        'phone' => $farmerData['phone'],
                        'other_phone' => $farmerData['other_phone'] ?? null,
                        'residence' => $farmerData['residence'],
                        'birthday' => $farmerData['birthday'],
                        'birth_place' => $farmerData['birth_place'],
                        'departement' => $user->departement,
                        'delegation' => $delegation?->delegation_name ?? '',
                        'agribusiness_id' => $user->agribusiness_id,
                        'kyc' => "-2",
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];

                    // Ajouter le commentaire s'il y a des numéros existants dans PUSH
                    if (!empty($comment)) {
                        $farmer['comment'] = $comment;
                    }

                    // Create new farmer
                    Farmer::create($farmer);
                    $newFarmers[] = $farmer;

                    // Log sync operation
                    DB::table('farmer_syncs')->insert([
                        'id' => Str::uuid(),
                        'user_id' => $user->id,
                        'farmer_id' => $farmerData['identifier'],
                        'action' => 'created',
                        'synced_at' => now()
                    ]);

                    $processedCount++;
                }

                // Add new numbers to the global list to check for duplicates in next iterations
                $allExistingPhoneNumbers = array_merge($allExistingPhoneNumbers, $currentNumbers);
                $allExistingPhoneNumbers = array_unique($allExistingPhoneNumbers);

                DB::commit();
            } catch (\Exception $e) {
                DB::rollBack();
                Log::error("Error processing farmer: " . $farmerData['identifier'] . " - " . $e->getMessage());

                // Add to error farmers but continue with the others
                $errorFarmers[] = [
                    'identifier' => $farmerData['identifier'],
                    'name' => $farmerData['firstname'] . ' ' . $farmerData['lastname'],
                    'phone' => $farmerData['phone'],
                    'error' => $e->getMessage()
                ];
            }

            // Mass insert new farmers
            if (!empty($toInsert)) {
                Farmer::insert($toInsert);
            }

            // Mass update existing farmers - use individual updates for SQL Server compatibility
            if (!empty($toUpdate)) {
                // Chunk updates to avoid long-running transactions
                foreach (array_chunk($toUpdate, 100) as $chunk) {
                    foreach ($chunk as $data) {
                        $id = $data['id'];
                        unset($data['id']);
                        Farmer::where('id', $id)->update($data);
                    }
                }
            }

            // Log sync operations
            if (!empty($syncRecords)) {
                DB::table('farmer_syncs')->insert($syncRecords);
            }

            // Send SMS to new farmers
            $this->sendRegistrationSms($newFarmers, $user);

            DB::commit();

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
                    'invalid_count' => count($invalidFarmers)
                ]
            ];

            // Si des doublons ou des enregistrements invalides existent, on change le statut en "partial_success"
            if (count($duplicateFarmers) > 0 || count($invalidFarmers) > 0) {
                $response['status'] = 'partial_success';
                $messages = [];
                if (count($duplicateFarmers) > 0) {
                    $messages[] = count($duplicateFarmers) . ' num�ros en double';
                }
                if (count($invalidFarmers) > 0) {
                    $messages[] = count($invalidFarmers) . ' enregistrements invalides';
                }
                $response['message'] = 'Synchronisation termin�e avec ' . implode(' et ', $messages);
                $response['message'] = 'Synchronisation terminée avec des numéros en double';
            }

            // Final JSON encoding safety check
            return response()->json($response, 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (\Exception $e) {
            DB::rollBack();

            // Get detailed error information
            $errorClass = get_class($e);
            $errorFile = $e->getFile();
            $errorLine = $e->getLine();
            $errorMessage = $e->getMessage();

            // Try to log with full details
            try {
                Log::error("Error syncing farmers", [
                    'class' => $errorClass,
                    'message' => $errorMessage,
                    'file' => $errorFile,
                    'line' => $errorLine,
                    'trace' => $e->getTraceAsString()
                ]);
            } catch (\Exception $logError) {
                // Ignore logging errors
            }

            // Clean the error message for JSON response
            $cleanMessage = mb_convert_encoding($errorMessage, 'UTF-8', 'UTF-8');

            return response()->json([
                'status' => 'error',
                'message' => 'Une erreur est survenue lors de la synchronisation',
                'error_details' => $cleanMessage,
                'error_class' => $errorClass,
                'error_location' => $errorFile . ':' . $errorLine
            ], 500);
        }

        // Send SMS to new farmers after processing all of them
        if (!empty($newFarmers)) {
            $this->sendRegistrationSms($newFarmers, $user);
        }

        $response = [
            'status' => 'success',
            'message' => 'Synchronisation terminée avec succès',
            'data' => [
                'created' => $processedCount,
                'updated' => $updatedCount,
                'duplicates' => $duplicateFarmers,
                'duplicates_count' => count($duplicateFarmers),
                'errors' => $errorFarmers,
                'errors_count' => count($errorFarmers)
            ]
        ];

        // Si des doublons ou erreurs existent, on change le statut
        if (count($duplicateFarmers) > 0 || count($errorFarmers) > 0) {
            $response['status'] = 'partial_success';
            $response['message'] = 'Synchronisation terminée avec des anomalies';
        }

        return response()->json($response);
    }

    protected function getAllExistingPhoneNumbers(array $farmers): array
    {
        $allPhones = array_merge(
            array_column($farmers, 'phone'),
            array_filter(array_column($farmers, 'other_phone'))
        );

        // Use DB query to get only phone numbers, avoiding loading full Eloquent models
        $phones = DB::table('farmers')
            ->whereIn('phone', $allPhones)
            ->orWhereIn('other_phone', $allPhones)
            ->get(['phone', 'other_phone']);

        return $phones->flatMap(fn($f) => [$f->phone, $f->other_phone])
            ->filter()
            ->unique()
            ->values()
            ->toArray();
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
