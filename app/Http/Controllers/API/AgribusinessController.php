<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
use App\Http\Controllers\Controller;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\AgribusinessSign;
use App\Models\AgribusinessSealed;
use App\Models\Departement;
use App\Models\Role;
use App\Models\Lot;
use App\Models\Sealed;
use Illuminate\Http\Request;
use App\Http\Requests\API\PosIdUpdateRequest;
use App\Utilities\OSms;
use Panelys\Sms\Sms;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Carbon\Carbon;

class AgribusinessController extends Controller
{

    /**
     * AgribusinessController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

	public function updatePosId(Request $request)
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

        $agribusiness = Agribusiness::where('reference', '=', $request->get('reference'))->first();
    	if (is_null($agribusiness)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Cette coopérative est inexistant."
            ], 400);
        }

    	if ($agribusiness->reference == $request->get('reference')) {
        	return response()->json([
            	'success' => false,
            	'message' => "Ce posId existe déjà dans la base de données."
            ], 400);
        }

    	$agribusiness->update([
        	'pos_id' => $request->get('pos_id')
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => "Modification du posId effectuée avec succès."
            ], 200);

    }

	public function createAgribusiness(Request $request)
    {

    	if(is_null($request->get('username')) || is_null($request->get('posId'))){
        	return response()->json([
            	'success' => false,
            	'message' => "Paramètres incorrectes"
            ], 403);
        }

    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }


		$username = $request->get('username');

		if (substr($username, 0, 3) === '225') {
			$username = substr($username, 3); // Remove the first 3 characters
		}
		
		$agribusiness_sign = AgribusinessSign::where('phone_pca', '=', $username)->first();
		if(is_null($agribusiness_sign))
		{
			$agribusiness_sign = AgribusinessSign::where('phone', '=', $username)->first();
		}

        $agribusiness = Agribusiness::where('reference', '=', $agribusiness_sign->matricule)->first();

    	if (is_null($agribusiness)) {

        	$departement = Departement::find($agribusiness_sign->departement);
			$agribusiness = new Agribusiness;
			$agribusiness->name = $agribusiness_sign->name;
			$agribusiness->reference = $agribusiness_sign->matricule;
			$agribusiness->sigle = $agribusiness_sign->sigle;
			$agribusiness->address = $agribusiness_sign->address;
			$agribusiness->email = $agribusiness_sign->email;
			$agribusiness->created_year = date('Y');
			$agribusiness->sms_amount = 0;
			$agribusiness->delegation_id = $agribusiness_sign->delegation_id;
			$agribusiness->departement = $departement->name;
			$agribusiness->city = $agribusiness_sign->address;
			$agribusiness->phone = ($agribusiness_sign->created_at >= "2024-02-07 00:00:00") ? $agribusiness_sign->phone_pca : $agribusiness_sign->phone;
			$agribusiness->manager = $agribusiness_sign->managerfistname.' '.$agribusiness_sign->managerlastname;
			$agribusiness->pos_id = $request->get('posId');
			$agribusiness->status = 1;
			$agribusiness->idSetbcCoop = Agribusiness::generateIdSetbcCoop();
			$agribusiness->created_at = Carbon::now();
			$agribusiness->updated_at = Carbon::now();
			$agribusiness->save();

        	global $user;

			$user = new User;
			$user->reference = $agribusiness_sign->phone;
			$user->lastname = $agribusiness_sign->managerlastname;
			$user->firstname = $agribusiness_sign->managerfistname;
			$user->delegation_id = '';
			$user->email = $agribusiness_sign->email;
			$user->username = $agribusiness_sign->phone;
			$user->username_panelys = $request->get('username');
			$user->phone = $agribusiness_sign->phone;
			$user->type = 'COOPERATIVE';
			$user->agribusiness_id = $agribusiness->id;
			$user->buyer_id = null;
			$user->is_active = 1;
			$user->password = bcrypt(trim($agribusiness_sign->phone));
			//$sms = new OSms();
			$sms = new Sms();
			//$sms->getTokenFromConsumerKey();
			//$sms->sendSms('tel:+225'.$user->phone,'tel:+225'.$user->phone, "[SETBC] Vos accès à votre espace. Login: ".$user->username." Mot de passe: ".$user->phone);
			$sms->send([$user->phone], "[SETBC] Vos accès à votre espace. Login: ".$user->username." Mot de passe: ".$user->phone);

    		$data = ['user' => $user, 'password' => $user->phone, 'phone_pca'=>$agribusiness_sign->phone_pca];

        	Mail::send('backend.user.mail', $data, function($message) {
            	global $user;
    			$message->to([
					$user->email,
					'i.fleifel@panelys.com',
					'e.botcheme@panelys.com',
					'c.nguetta@panelys.com',
					'ekjd06@yahoo.fr',
					'agbozia@panelys.com',
					'a.nadou@panelys.com'
				], $user->lastname.' '.$user->firstname)->subject('Création de compte admin coopérative');
			});

        	if ($user->save()) {

				$user->roles()->sync(Role::whereName('ADMIN. COOPERATIVE')->first()->id);

				return response()->json([
					'success' => true,
					'message' => "Coopérative ajoutée avec succés"
				], 200);
			}
        }

		return response()->json([
			'success' => true,
			'message' => "Coopérative dèjà existante"
		], 200);
    }

	public function disabledAgribusiness(Request $request)
    {
    	if (!$request->user()->isPartner()) {
        	return response()->json([
            	'success' => false,
            	'message' => "Accès non autorisé."
            ], 403);
        }

    	if(is_null($request->get('status')) || is_null($request->get('posId'))){
        	return response()->json([
            	'success' => false,
            	'message' => "Paramètres incorrectes"
            ], 403);
        }

        $agribusiness = Agribusiness::where('pos_id', '=', $request->get('posId'))->first();
		$status =  $request->get('status')==true ? 1 : 0;

    	if (is_null($agribusiness)) {
        	return response()->json([
            	'success' => false,
            	'message' => "Cette coopérative est inexistant."
            ], 400);
        }


    	$agribusiness->update([
        	'status' => $status
        ]);

    	return response()->json([
            	'success' => true,
            	'message' => $status==1 ? "Coopérative activée avec succès." : "Coopérative désactivée avec succès."
            ], 200);

    }

	public function updatePhoneDelegate($oldPhone, $newPhone){
		$delegate = User::where('phone','=', $oldPhone)->first();
		$delegate->phone = $newPhone;
		$delegate->save();
		return response()->json([
			'success' => true,
			'message' => "Le numero de ce Delegué  a bien été modifié",
		], 200);
	}

	public function updatePhoneCooperative($posId,  $newPhone){
		$agribusiness = Agribusiness::where('pos_id','=', $posId)->first();
		$agribusiness->phone = $newPhone;
		$agribusiness->save();
		return response()->json([
			'success' => true,
			'message' => "Le numero de cette Coopérative a bien été modifié",
		], 200);
	}

	public function index()
	{
		$agribusinesses = Agribusiness::select('name', 'reference', 'sigle')
			->where('status', 1)
			->get();

		return response()->json([
			'success' => true,
			'data' => $agribusinesses
		], 200);
	}

	/**
	 * Bulk create sealeds for an agribusiness
	 *
	 * @param Request $request
	 * @param string $agribusiness_id
	 * @return \Illuminate\Http\JsonResponse
	 */
	public function bulkCreateSealeds(Request $request, $agribusiness_id)
	{
		// Validate request
		$validator = Validator::make($request->all(), [
			'sealeds' => 'required|array|min:1',
			'sealeds.*.from' => 'required|string',
			'sealeds.*.to' => 'required|string',
		]);

		if ($validator->fails()) {
			return response()->json([
				'status' => 'error',
				'message' => 'Validation failed',
				'errors' => $validator->errors()
			], 422);
		}

		// Check if agribusiness exists by reference
		$agribusiness = Agribusiness::where('reference', $agribusiness_id)->first();
		if (!$agribusiness) {
			return response()->json([
				'status' => 'error',
				'message' => 'Agribusiness not found'
			], 404);
		}

		// Check user permissions
		if (!$request->user()->isAdmin() && !$request->user()->isPartner()) {
			return response()->json([
				'status' => 'error',
				'message' => 'Unauthorized access'
			], 403);
		}

		$createdCount = 0;

		// Vérifier toutes les plages avant la première attribution.
		foreach ($request->sealeds as $range) {
			app(SealedFormatPolicy::class)->assertRange($range['from'], $range['to'], $agribusiness);
		}
		$skippedCount = 0;
		$errors = [];
		$userId = $request->user()->id;

		// First, check if all sealeds exist and collect missing ones
		$missingSealeds = [];
		$sealedIdsToLink = [];
		
		foreach ($request->sealeds as $sealedRange) {
			$from = $sealedRange['from'];
			$to = $sealedRange['to'];

			// Extract parts from the codes - support both formats: PREFIX123 and 123456
			$fromIsNumeric = preg_match('/^\d+$/', $from);
			$toIsNumeric = preg_match('/^\d+$/', $to);
			
			$prefix = '';
			$numberLength = 0;
			
			if ($fromIsNumeric && $toIsNumeric) {
				// Pure numeric format (e.g., 01232400000900)
				$prefix = '';
				$startNum = intval($from);
				$endNum = intval($to);
				$numberLength = strlen($from);
			} else {
				// Alphanumeric format (e.g., SCELL001)
				preg_match('/([A-Z]+)(\d+)/', $from, $fromMatches);
				preg_match('/([A-Z]+)(\d+)/', $to, $toMatches);
				
				if (empty($fromMatches) || empty($toMatches)) {
					$errors[] = "Invalid format for range: {$from} - {$to}";
					continue;
				}
				
				$prefix = $fromMatches[1];
				$toPrefix = $toMatches[1];
				
				if ($prefix !== $toPrefix) {
					$errors[] = "Prefix mismatch in range: {$from} - {$to}";
					continue;
				}
				
				$startNum = intval($fromMatches[2]);
				$endNum = intval($toMatches[2]);
				$numberLength = strlen($fromMatches[2]);
			}

			if ($startNum > $endNum) {
				$errors[] = "Invalid range: {$from} - {$to} (start > end)";
				continue;
			}

			// Check for missing sealeds in this range
			for ($i = $startNum; $i <= $endNum; $i++) {
				if ($prefix === '') {
					// Pure numeric format - preserve leading zeros
					$code = str_pad($i, $numberLength, '0', STR_PAD_LEFT);
				} else {
					// Alphanumeric format
					$code = $prefix . str_pad($i, $numberLength, '0', STR_PAD_LEFT);
				}
				$sealed = Sealed::where('code', $code)->first();
				
				if (!$sealed) {
					$missingSealeds[] = $code;
				} else {
					$sealedIdsToLink[$code] = $sealed->id;
				}
			}
		}

		// If any sealeds don't exist, return error
		if (!empty($missingSealeds)) {
			return response()->json([
				'status' => 'error',
				'message' => 'Certains scellés n\'existent pas dans la base de données',
				'data' => [
					'missing_sealeds' => array_slice($missingSealeds, 0, 10), // Show max 10 examples
					'total_missing' => count($missingSealeds)
				]
			], 400);
		}

		// If validation errors exist, return them
		if (!empty($errors)) {
			return response()->json([
				'status' => 'error',
				'message' => 'Validation failed',
				'errors' => $errors
			], 422);
		}

		// If no sealeds to link, return error
		if (empty($sealedIdsToLink)) {
			return response()->json([
				'status' => 'error',
				'message' => 'No sealeds to link'
			], 400);
		}

		DB::beginTransaction();
		try {
			$agribusinessSealedsToInsert = [];
			
			foreach ($sealedIdsToLink as $code => $sealedId) {
				// Check if already linked to this agribusiness
				$alreadyLinked = AgribusinessSealed::where('agribusiness_id', $agribusiness->id)
					->where('sealed_id', $sealedId)
					->exists();
				
				if ($alreadyLinked) {
					$skippedCount++;
					continue;
				}
				
				// Create agribusiness_sealed relationship
				$agribusinessSealedsToInsert[] = [
					'id' => \Illuminate\Support\Str::uuid(),
					'agribusiness_id' => $agribusiness->id,
					'sealed_id' => $sealedId,
					'assigned_by' => $userId,
					'assigned_at' => now(),
					'created_at' => now(),
					'updated_at' => now(),
				];
				
				// Insert in batches of 500 to avoid memory issues
				if (count($agribusinessSealedsToInsert) >= 500) {
					AgribusinessSealed::insert($agribusinessSealedsToInsert);
					$createdCount += count($agribusinessSealedsToInsert);
					$agribusinessSealedsToInsert = [];
				}
			}
			
			// Insert remaining relationships
			if (!empty($agribusinessSealedsToInsert)) {
				AgribusinessSealed::insert($agribusinessSealedsToInsert);
				$createdCount += count($agribusinessSealedsToInsert);
			}

			DB::commit();

			return response()->json([
				'status' => 'success',
				'message' => 'Scellés ajoutés avec succès',
				'data' => [
					'created_count' => $createdCount,
					'skipped_count' => $skippedCount,
					'errors' => $errors
				]
			], 200);

		} catch (\Exception $e) {
			DB::rollBack();
			
			return response()->json([
				'status' => 'error',
				'message' => 'An error occurred while creating sealeds',
				'error' => $e->getMessage()
			], 500);
		}
	}

	/**
	 * Get sealeds assigned to the cooperative of the logged-in user
	 *
	 * @param Request $request
	 * @return \Illuminate\Http\JsonResponse
	 */
	public function getAgribusinessSealeds(Request $request)
	{
		$user = $request->user();

		// Check if user has an associated agribusiness
		if (!$user->agribusiness_id) {
			return response()->json([
				'status' => 'error',
				'message' => 'User is not associated with any agribusiness'
			], 403);
		}

		// Get the agribusiness
		$agribusiness = Agribusiness::find($user->agribusiness_id);
		if (!$agribusiness) {
			return response()->json([
				'status' => 'error',
				'message' => 'Associated agribusiness not found'
			], 404);
		}

		// Get pagination parameters
		$perPage = $request->get('per_page', 10000);
		$page = $request->get('page', 1);
		$search = $request->get('search', '');
		$statut = $request->get('statut', ''); // Filter by statut (USED, NO USED)

		// Build optimized query with direct join to avoid N+1 and SQL Server 2100 binding limit
		$query = DB::table('agribusiness_sealeds as ags')
			->join('sealeds as s', 'ags.sealed_id', '=', 's.id')
			->where('ags.agribusiness_id', $agribusiness->id)
			->select('s.code', 's.statut');

        $formats = app(SealedFormatPolicy::class)->allowedFormats($agribusiness);
        $query->whereIn('s.id', Sealed::select('id')->where(function ($visible) use ($formats) {
            $visible->where(function ($legacy) {
                    $legacy->withoutAdditionalFormats();
                })
                ->orWhere(function ($additional) use ($formats) {
                    $additional->additionalFormatCandidates($formats);
                });
        }));

		// Add search filter if provided
		if (!empty($search)) {
			$query->where('s.code', 'LIKE', '%' . $search . '%');
		}

		// Add statut filter if provided
		if (!empty($statut)) {
			$query->where('s.statut', $statut);
		}

		// Get total count before pagination
		$total = $query->count();

		// Apply pagination
		$sealedsData = $query->orderBy('ags.assigned_at', 'desc')
			->skip(($page - 1) * $perPage)
			->take($perPage)
            ->get()->filter(function ($sealed) use ($formats) {
                return ! SealedFormatPolicy::isNewFormat((string) $sealed->code)
                    || SealedFormatPolicy::allowsCode((string) $sealed->code, $formats);
            })->values();

		// Calculate pagination metadata
		$lastPage = ceil($total / $perPage);
		$from = $total > 0 ? (($page - 1) * $perPage) + 1 : null;
		$to = min($page * $perPage, $total);

		return response()->json([
			'status' => 'success',
			'message' => 'Sealeds retrieved successfully',
			'data' => [
				'sealeds' => $sealedsData,
				'pagination' => [
					'total' => $total,
					'per_page' => (int) $perPage,
					'current_page' => (int) $page,
					'last_page' => (int) $lastPage,
					'from' => $from,
					'to' => $to
				]
			]
		], 200);
	}
}
