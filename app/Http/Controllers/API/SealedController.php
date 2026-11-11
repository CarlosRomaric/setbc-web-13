<?php

namespace App\Http\Controllers\API;

use App\Services\Sealed\SealedFormatPolicy;
use App\Http\Controllers\Controller;
use App\Http\Resources\SealedResource;
use App\Models\Sealed;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SealedController extends Controller
{

    /**
     * SealedController constructor.
     */
    public function __construct()
    {
        $this->middleware('auth:api');
    }

    /**
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function index(Request $request)
    {
        $start = '';
        $end = '';

        switch(auth()->user()->agribusiness->reference) {
            case 'SC081022':
                $start = '08242500000001';
                $end = '08242500005000';
                break;
            
            case 'SC081396':
                $start = '08242500005001';
                $end = '08242500006600';
                break;

            case 'SC082142':
                $start = '08242500006601';
                $end = '08242500008700';
                break;

            case 'SC082353':
                $start = '08242500008701';
                $end = '08242500011700';
                break;
            
            default:
                $request->merge(['departement' => auth()->user()->departement->name]);
                break;
        }


        $additionalFormats = app(SealedFormatPolicy::class)->allowedFormats($request->user()->agribusiness);
        $sealeds = Sealed::where(function ($query) use ($request, $start, $end, $additionalFormats) {
            $query->where(function ($legacy) use ($request, $start, $end) {
                $legacy->withoutAdditionalFormats();
                if ($start !== '' && $end !== '') {
                    $legacy->whereBetween('code', [$start, $end]);
                } else {
                    $legacy->whereHas('lot.departement', function ($departement) use ($request) {
                        $departement->where('name', $request->user()->departement->name);
                    });
                }
            });
            if ($additionalFormats) {
                $query->orWhere(function ($new) use ($additionalFormats) {
                    $new->additionalFormatCandidates($additionalFormats);
                });
            }
        })->orderBy('code')->orderBy('id')->paginate($request->get('perPage', $start !== '' ? 10000 : 100));


        // SQL Server ne sait pas appliquer une regex PCRE : filtrage exact des candidats de cette page.
        $sealeds->setCollection($sealeds->getCollection()->filter(function ($sealed) use ($additionalFormats) {
            return ! SealedFormatPolicy::isNewFormat((string) $sealed->code)
                || SealedFormatPolicy::allowsCode((string) $sealed->code, $additionalFormats);
        })->values());

        return SealedResource::collection($sealeds)
            ->additional([
                'success' => true,
                'message' => 'Returned sealeds list.'
            ]);
    }

    /**
     * @param Request $request
     * @return JsonResponse|AnonymousResourceCollection
     */
    public function used(Request $request)
    {
        $formats = app(SealedFormatPolicy::class)->allowedFormats($request->user()->agribusiness);
        $sealed = Sealed::where('statut', 'USED')
            ->where(function ($query) use ($formats) {
                $query->where(function ($legacy) {
                    $legacy->withoutAdditionalFormats();
                })
                    ->orWhere(function ($additional) use ($formats) {
                    $additional->additionalFormatCandidates($formats);
                });
            })
            ->filterByDate($request->only('date'))
            ->get()->filter(function ($sealed) use ($formats) {
                return ! SealedFormatPolicy::isNewFormat((string) $sealed->code)
                    || SealedFormatPolicy::allowsCode((string) $sealed->code, $formats);
            })->values();

        return SealedResource::collection($sealed)
            ->additional([
                'success' => true,
                'message' => 'Returned used sealed list.'
            ]);
    }
}
