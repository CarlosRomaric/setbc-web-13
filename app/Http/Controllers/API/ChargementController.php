<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\API\ChargementCreateRequest;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;

use App\Models\Storage;
use App\Models\VerifiedPurchase;
use App\Support\Collection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Services\Chargement\ChargementIntrouvable;
use App\Services\Chargement\ClotureChargement;
use App\Models\PurchaseItem;
use Illuminate\Support\Facades\Redis;


use Log;
// use Junges\Kafka\Facades\Kafka;
// use Junges\Kafka\Message\Message;

class ChargementController extends Controller
{
    public $test_agribusiness = [];
    /**
     * ChargementController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
        $test_agribusiness = config('testAccounts.agribusinesses');

        foreach ($test_agribusiness as $agri) {
            array_push($this->test_agribusiness, $agri);
        }
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        $perPage = $request->get('perPage', 100);
        $storageId = $request->storage_id;

        $storage = Storage::find($storageId);

        if (auth()->user()->phone == '0574523086') {
            $storage = Storage::find('f16503f7-2378-4fa8-913e-c307b384c485');
        }



        if (!$storage) {
            return response()->json([
                'success' => false,
                'message' => 'Storage not found.'
            ], 404);
        }

        $data = $storage->chargements()
            ->with([
                'speculation',
                'storages',
                'chargementItems' => function ($query) {
                    $query->with('sealed')->take(10);
                }
            ])
            ->withCount('chargementItems') // Add this line to count chargementItems
            ->orderByDesc('chargements.created_at')
            ->paginate($perPage);



        return response()->json([
            'success' => true,
            'message' => 'Chargement list returned successfully.',
            'data' => $data
        ]);
    }

    /**
     * @param ChargementCreateRequest $request
     * @return JsonResponse
     */
    public function store(ChargementCreateRequest $request)
    {
        app(SealedFormatPolicy::class)->assertItems($request->get('items'), $request->user()->agribusiness);

        try {

            // Enregistré tout de suite : les sacs sont déjà en base depuis le
            // scan, il ne reste que le statut (voir ClotureChargement).
            $resultat = app(ClotureChargement::class)->enregistrer(
                $request->user(),
                (string) $request->get('status'),
                $request->get('items')
            );

            return response()->json([
                'success' => true,
                'message' => 'Les données ont bien été enregistrées.',
                'data' => [
                    'success' => true,
                    'total' => count($request->get('items')),
                    'status' => $resultat['chargement']->status,
                    'load_quantity' => $resultat['chargement']->load_quantity,
                    'sacs_rattrapes' => $resultat['rattrapes'],
                    'sacs_ignores' => $resultat['ignores'],
                ]
            ], 200);

        } catch (ChargementIntrouvable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 404);
        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function sidore(Request $request)
    {
        if (!$request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $json_response = [];
        $test_agribusiness = $this->test_agribusiness;
        $chargements = Chargement::with('user.agribusiness', 'speculation', 'year', 'chargementItems')
            ->where('status', 'Terminé')
            ->when($request->get('reference'), function ($query) use ($request) {
                $query->whereReference($request->get('reference'));
            })
            ->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('end_chargement', [$request->get('start_date'), $request->get('end_date')]);
            })
            ->orderBy('created_at', 'desc')
            ->whereDoesntHave('user.agribusiness', function ($query) use ($test_agribusiness) {
                $query->whereIn('id', $test_agribusiness);
            })->paginate($request->get('perPage', 100));



        $certificate_dictionary = [
            "ORDINAIRE" => "001",
            "FAIRTRADE" => "202",
            "UTZ" => "203",
            "RAINFOREST" => "304",
        ];

        foreach ($chargements as $chargement) {

            // $chargement_items = [];
            // $load_quantity = 0;

            // foreach ($chargement->chargementItems as $chargementItem) {

            //     $sealed = Sealed::where('id', $chargementItem->sealed_id)->first();

            //     $purchase = PurchaseItem::where('code', $sealed->code)->first()->purchase;

            //     $farmer = $purchase->farmer;


            //     $chargement_items[] = [
            //         "code_chargement" => $chargement->reference,
            //         'producteur_id' => $farmer->identifier,
            //         'code_scelle' => $sealed->code,
            //         "poids_sac" => $chargementItem->weight,
            //         "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
            //         "coordonne_gps_parcelle" => null,
            //         "coordonne_gps_achat" => $purchase->latitude . ',' . $purchase->longitude,
            //         // "date_chargement" => date('d/m/Y H:i:s', strtotime($chargementItem->created_at)),
            //         "certification_id" => isset($certificate_dictionary[$purchase->certifications]) ? $certificate_dictionary[$purchase->certifications] : $purchase->certifications,
            //     ];

            //     $load_quantity += $chargementItem->weight;
            // }

            $datas = [
                "code_chargement" => $chargement->reference,
                "adg" => $chargement->user->firstname . ' ' . $chargement->user->lastname . '|' . $chargement->user->phone,
                "produit_id" => $chargement->speculation->speculation_name == 'Cacao' ? 2 : 1,
                "quantite_souhaitee" => $chargement->quantity,
                "quantite_chargee" => $chargement->load_quantity,
                "date_creation_chargement" => date('d/m/Y H:i:s', strtotime($chargement->created_at)),
                "nombre_sacs" => $chargement->chargementItems->count(),
                "fournisseur_id" => $chargement->user->agribusiness->reference,
                "traite_id" => ($chargement->speculation->speculation_name == "Café") ? 1 : (($chargement->year->type == "Campagne principale") ? 1 : 2),
                "campagne_id" => $chargement->year->ccc_id,
                "date_fin_chargement" => $chargement->end_chargement
                // "prix_bord_champs" => $chargement->year ? $chargement->year->price : '',
                // "chargements_items" => $chargement_items,
            ];

            $json_response[] = $datas;
        }

        return response()->json([
            "chargements" => $json_response,
            "pagination" => [
                "total_number_of_elements" => $chargements->total(),
                "per_page" => $chargements->perPage(),
                "current_page" => $chargements->currentPage(),
                "number_of_pages" => $chargements->lastPage(),
            ],

        ], 200);
    }


    public function items(Request $request)
    {
        if (!$request->user()->isPartner()) {
            return response()->json([
                'success' => false,
                'message' => "Accès non autorisé."
            ], 403);
        }

        $json_response = [];
        $test_agribusiness = $this->test_agribusiness;

        if (!is_null($request->code_chargement)) {
            $chargementsItems = ChargementItem::whereHas('chargements', function ($query) use ($request) {
                $query->where('reference', $request->code_chargement);
            })->with('chargements')->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
                ->whereDoesntHave('user.agribusiness', function ($query) use ($test_agribusiness) {
                    $query->whereIn('id', $test_agribusiness);
                })
                ->paginate($request->get('perPage', 100));
        } else {
            $chargementsItems = ChargementItem::with('chargements')->when($request->get('start_date') && $request->get('end_date'), function ($query) use ($request) {
                $query->whereBetween('created_at', [$request->get('start_date'), $request->get('end_date')]);
            })
                ->whereDoesntHave('user.agribusiness', function ($query) use ($test_agribusiness) {
                    $query->whereIn('id', $test_agribusiness);
                })
                ->paginate($request->get('perPage', 100));
        }

        $chargement_items = [];

        $certificate_dictionary = [
            "ORDINAIRE" => "001",
            "FAIRTRADE" => "202",
            "UTZ" => "203",
            "RAINFOREST" => "304",
        ];

        foreach ($chargementsItems as $chargementItem) {
            $farmer = $chargementItem->sealed->purchaseItem->first()->purchase->farmer;
            $purchase = $chargementItem->sealed->purchaseItem->first()->purchase;

            $chargement_items[] = [
                "code_chargement" => isset($chargementItem->chargements) ? $chargementItem->chargements->reference : $request->code_chargement,
                'reference_setbc' => $chargementItem->sealed->purchaseItem->first()->purchase->reference,
                'producteur_id' => $farmer->identifier,
                'code_scelle' => $chargementItem->sealed->code,
                "poids_sac" => $chargementItem->weight,
                "date_achat" => date('d/m/Y H:i:s', strtotime($purchase->created_at)),
                "coordonne_gps_parcelle" => null,
                "coordonne_gps_achat" => $purchase->latitude . ',' . $purchase->longitude,
                // "date_chargement" => date('d/m/Y H:i:s', strtotime($chargementItem->created_at)),
                "certification_id" => isset($certificate_dictionary[$purchase->certifications]) ? $certificate_dictionary[$purchase->certifications] : $purchase->certifications,
            ];

        }


        return response()->json([
            "chargements_items" => $chargement_items,
            "pagination" => [
                "total_number_of_elements" => $chargementsItems->total(),
                "per_page" => $chargementsItems->perPage(),
                "current_page" => $chargementsItems->currentPage(),
                "number_of_pages" => $chargementsItems->lastPage(),
                // "from" => $chargementsItems->firstItem(),
                // "to" => $chargementsItems->lastItem()
            ],


        ], 200);

    }

    public function refresh($reference)
    {

        $chargement = Chargement::with('storages')
            ->where('reference', '=', $reference)
            ->first();




        if ($chargement) {

            if (auth()->user()->type == 'MAGASINIER') {

                if ($reference != null) {
                    //$chrgReference = $reference;
                    $dataChrg = collect(Redis::zrange('chrg:' . $reference, 0, -1))->toArray();
                } else {
                    $userId = auth()->user()->id;
                    $dataChrg = collect(Redis::zrange('mag:' . $userId, 0, -1))->toArray();
                }
                $sealeds = [];

                if (empty($dataChrg)) {
                    $dataChrg = $this->codesDuChargementEnBase($chargement);
                }

                // Une requête par paquet de codes, plus une par sac : 2 à 3
                // requêtes par sac faisaient 62 s pour 844 sacs (18/11/2026),
                // le TPE abandonnant vers 30 s.
                $achatsParCode = $this->achatsParCode($dataChrg);
                $storageId = null;

                foreach ($dataChrg as $element) {

                    $purchase_items = $achatsParCode[(string) $element] ?? [];

                    if (empty($purchase_items)) {
                        return response()->json([
                            'code' => 400,
                            'message' => 'Purchase Item with code ' . $element . 'is not found'
                        ]);
                    }

                    // Même règle qu'avant : poids cumulé si le scellé figure
                    // dans plusieurs achats, sinon le poids de son seul achat.
                    $purchase_item = $purchase_items[0];
                    $weight = $purchase_item->weight;
                    if (count($purchase_items) > 1) {
                        $weight = 0;
                        foreach ($purchase_items as $pi) {
                            $weight = $weight + $pi->weight;
                        }
                    }

                    if ($storageId === null) {
                        $storageId = $chargement->storages->first()->id;
                    }

                    $sealeds[] = (object) [
                        'code' => $purchase_item->code,
                        'weight' => $weight,
                        'purchase_id' => $purchase_item->purchase_id,
                        'chargement_id' => $chargement->id,
                        'status' => 'CORRECT',
                        'storage_id' => $storageId
                    ];
                }

            } else {
                return response()->json([
                    'code' => 400,
                    'error' => 'Vous devez être un magasinier pour effectuer cette action'
                ], 404);
            }



            $data = [
                'reference' => $chargement->reference,
                'status' => $chargement->status,
                'sealeds' => $sealeds
            ];

            return response()->json($data);
        } else {
            return response()->json(['error' => 'Chargement not found'], 404);
        }

    }

    /**
     * Les codes des sacs d'un chargement, en une requête (l'accesseur
     * ChargementItem::code chargeait le scellé sac par sac).
     */
    private function codesDuChargementEnBase(Chargement $chargement): array
    {
        return ChargementItem::query()
            ->toBase()
            ->leftJoin('sealeds', 'sealeds.id', '=', 'chargement_items.sealed_id')
            ->where('chargement_items.chargement_id', $chargement->id)
            ->orderBy('chargement_items.created_at')
            ->pluck('sealeds.code')
            ->map(function ($code) {
                return (string) $code;
            })
            ->all();
    }

    /**
     * Les lignes d'achat de ces codes, groupées par code. Par paquets de 1 000 :
     * SQL Server refuse plus de 2 100 paramètres par requête.
     */
    private function achatsParCode($codes): array
    {
        $parCode = [];
        $codes = collect($codes)->map(function ($code) {
            return (string) $code;
        })->unique()->values();

        foreach ($codes->chunk(1000) as $paquet) {
            $lignes = PurchaseItem::query()
                ->toBase()
                ->whereIn('code', $paquet->values()->all())
                ->get(['code', 'weight', 'purchase_id']);

            foreach ($lignes as $ligne) {
                $parCode[(string) $ligne->code][] = $ligne;
            }
        }

        return $parCode;
    }

    public function changeStatus(Request $request, $reference)
    {
        $request->validate([
            'new_status' => 'required|in:En pause,En attente,Terminé',
        ]);

        $chargement = Chargement::where('reference', '=', $reference)->first();

        if (!$chargement) {
            return response()->json(['error' => 'Chargement not found'], 404);
        } else {
            $chargement->status = $request->input('new_status');
            $chargement->save();
        }

        return response()->json(['success' => true, 'message' => 'Status updated successfully']);


    }

}