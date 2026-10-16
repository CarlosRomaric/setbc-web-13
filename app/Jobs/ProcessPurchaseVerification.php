<?php

namespace App\Jobs;

use App\Services\Sealed\SealedFormatPolicy;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Sealed;
use App\Models\ChargementItem;
use App\Models\PurchaseItem;
use App\Models\VerifiedPurchase;
use App\Models\VerifiedPurchaseItem;
use Illuminate\Support\Facades\Redis;
use Log;
class ProcessPurchaseVerification implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $request = '';

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($request)
    {
        $this->request = $request;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $request = $this->request;
        $user = \App\Models\User::findOrFail($request['user_id']);
        app(SealedFormatPolicy::class)->assertItems($request['items'], $user->agribusiness);
        $data = collect();
        $verifiedPurchase = null;
        
        $items = $request['items'];
    
        // Gather all codes from items
        $codes = collect($items)->pluck('code')->unique()->toArray();
        // Log::info("number of received codes");
        // Log::info(count($codes));

        // Fetch all sealed items
        $sealedItems = Sealed::whereIn('code', $codes)->get()->keyBy('code');
        // Log::info("Get All Sealeds");
        // Log::info(count($sealedItems));

        // Fetch all purchase items - if duplicate codes exist, keep the LATEST one by created_at
        $purchaseItems = PurchaseItem::whereIn('code', $codes)
            ->orderBy('created_at', 'desc')
            ->get()
            ->unique('code')
            ->keyBy('code');
        // Log::info("purchase items");
        // Log::info(count($purchaseItems))
        ;
        foreach ($items as $item) {
            try {
                $item = (object) $item;
                
                $sealed = $sealedItems->get($item->code);
                if (!is_null($sealed)) {
                    $chargementItem = ChargementItem::where('sealed_id', $sealed->id)->first();
                    if (is_null($chargementItem)) {
                        $sealed->status = 'CORRECT';
                    }
                }
    
                if (!isset($item->purchase_id) || is_null($item->purchase_id)) {
                    $purchaseItem = $purchaseItems->get($item->code);
                    if (!is_null($purchaseItem)) {
                        $item->purchase_id = $purchaseItem->purchase_id;
                    } else {
                        Log::info("ISSUE with " . $item->code);
                    }
                }
    
                if (!isset($item->status) || is_null($item->status)) {
                    $item->status = 'CORRECT';
                }
    
                if (!is_null($item->purchase_id)) {
                    $verifiedPurchase = VerifiedPurchase::updateOrCreate(
                        ['purchase_id' => $item->purchase_id],
                        [
                            'reference' => $this->purchaseReceiptReference(),
                            'storage_id' => $item->storage_id,
                            'user_id' => $request['user_id'],
                            'latitude' => $item->latitude ?? 0,
                            'longitude' => $item->longitude ?? 0,
                        ]
                    );
    
                    VerifiedPurchaseItem::updateOrCreate(
                        ['verified_purchase_id' => $verifiedPurchase->id, 'code' => $item->code],
                        [
                            'status' => $item->status,
                            'purchase_item_id' => $purchaseItems->get($item->code)->id
                        ]
                    );
    
                    $verifiedPurchaseReceipt = VerifiedPurchase::with(['items' => function ($query) use ($item) {
                        $query->where('code', $item->code);
                    }, 'purchase.farmer', 'purchase.purchaseItems', 'purchase.user', 'purchase.year.speculation', 'user', 'storage'])
                        ->where('id', '=', $verifiedPurchase->id)
                        ->first();
    
                    $data->push($verifiedPurchaseReceipt);
                }
            } catch (\Throwable $th) {
                Log::error("Error processing item: " . $th->getMessage());
            }
        }
    }
    

    private function generatePurchaseReceiptRef()
    {
        $firstPrefix = random_int(100, 999);
        $secondPrefix = random_int(100, 999);

        return "REP-{$firstPrefix}-{$secondPrefix}";
    }

    private function purchaseReceiptReference()
    {
        $reference = $this->generatePurchaseReceiptRef();
        if (VerifiedPurchase::query()->where('reference', '=', $reference)->exists()) {
            $this->purchaseReceiptReference();
        }
        return $reference;
    }
}