<?php

namespace App\Jobs;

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
        $verifiedPurchase = null;
        $data = collect();

        $itemsCollection = collect($this->request['items']);
        $sortedItems = $itemsCollection->sortBy('code');
        $firstFiveItems = $sortedItems->take(5);
        $concatenatedCodes = $firstFiveItems->pluck('code')->join('');
        Redis::set('items_' . $concatenatedCodes, json_encode($this->request['items']));

        foreach ($request['items'] as $item) {
        

            try {
                

                $item = (object) $item;

                $sealed = Sealed::where('code',$item->code)->first();
    
                if(!is_null($sealed))
                {
                    $chargement_item = ChargementItem::where('sealed_id',$sealed->id)->first();
                    if(is_null($chargement_item))
                    {
                        $sealed->status = 'CORRECT';
                    }
                }
    
                if(isset($item->purchase_id))
                {
                    //if purchase id is null retrieve purchase id @todo quick fix for mobile app version 1.0.15
                    if(is_null($item->purchase_id))
                    {
                        $purchaseItem = PurchaseItem::where('code',$item->code)->first();
                        if(!is_null($purchaseItem))
                        {
                            $item->purchase_id = $purchaseItem->purchase_id;
                        }else{
                            Log::info("issue with ". $item->code);
                        }
    
                    }
                }else{
                    $purchaseItem = PurchaseItem::where('code',$item->code)->first();
                    if(!is_null($purchaseItem))
                    {
                        $item->purchase_id = $purchaseItem->purchase_id;
                    }else{
                        Log::info("ISSUE with ". $item->code);
                    }
                }
    
    
                if(isset($item->status))
                {
                    if(is_null($item->status))
                    {
                        $item->status = 'CORRECT';
                    }
                }else{
                    $item->status = 'CORRECT';
    
                }
    
                //if status is null set default status to Correct @todo quick fix for mobile app version 1.0.15
    
                if(!is_null($item->purchase_id))
                {
                        $verifiedPurchase = VerifiedPurchase::query()
                        ->firstOrCreate(['purchase_id' => $item->purchase_id], [
                            'reference' => $this->purchaseReceiptReference(),
                            'storage_id' => $item->storage_id,
                            'purchase_id' => $item->purchase_id,
                            'user_id' => $request['user_id'],
                            'latitude' => isset($item->latitude) ? $item->latitude : 0,
                            'longitude' => isset($item->longitude) ? $item->longitude: 0,
                        ]);
        
                    VerifiedPurchaseItem::updateOrCreate(['verified_purchase_id' => $verifiedPurchase->id, 'code' => $item->code], [
                        'status' => $item->status,
                        'purchase_item_id' => PurchaseItem::query()
                            ->where('purchase_id', '=', $item->purchase_id)
                            ->where('code', '=', $item->code)
                            ->first()
                            ->id
                    ]);
        
                    $verifiedPurchaseReceipt = VerifiedPurchase::with(['items' => function($query) use($item) {
                            $query->where('code', $item->code);
                        }, 'purchase.farmer', 'purchase.purchaseItems', 'purchase.user', 'purchase.year.speculation', 'user', 'storage'])
                        ->where('id', '=', $verifiedPurchase->id)
                        ->first();
        
                    $data->push($verifiedPurchaseReceipt);
                }




            } catch (\Throwable $th) {
                //throw $th;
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