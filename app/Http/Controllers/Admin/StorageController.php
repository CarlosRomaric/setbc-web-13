<?php

namespace App\Http\Controllers\Admin;

use App\Actions\GetSelectedYear;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use App\Models\Storage;
use App\Models\Year;

class StorageController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

	public $year;

    public function index()
    {
        $this->authorize('MAGASIN LISTE');
        return view('backend.storage.index');
    }

    public function show(Storage $storage)
    {
        $this->authorize('MAGASIN LISTE');

        $selectedYear = (new GetSelectedYear)->run();

        session()->put('storage_id', $storage->id);

        $total = $storage->verifiedPurchases->reduce(function ($total, $verifiedPurchase) use ($selectedYear) {
            return $total + ($verifiedPurchase->items->reduce(function ($t, $VerifiedPurchaseItem) use ($selectedYear) {
                    $year = Year::find($VerifiedPurchaseItem->purchaseItem->purchase->year_id);
                    if ($VerifiedPurchaseItem->status == 'CORRECT' && $year->speculation->speculation_name == $selectedYear->speculation->speculation_name) {
                        return $t + 1;
                    }
                    return $t + 0;
                }, 0));
        }, 0);

        $weight = $storage->verifiedPurchases->reduce(function ($total, $verifiedPurchase) use ($selectedYear) {
            return $total + ($verifiedPurchase->items->reduce(function ($t, $VerifiedPurchaseItem) use ($selectedYear) {
                    $year = Year::find($VerifiedPurchaseItem->purchaseItem->purchase->year_id);
                    if ($VerifiedPurchaseItem->status == 'CORRECT' && $year->speculation->speculation_name == $selectedYear->speculation->speculation_name) {
                        return $t + $VerifiedPurchaseItem->purchaseItem->weight;
                    }
                    return $t + 0;
                }, 0));
        }, 0);

        return view('backend.storage.show',compact('storage','weight', 'total'));
    }
}
