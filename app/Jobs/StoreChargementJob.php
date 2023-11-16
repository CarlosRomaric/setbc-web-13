<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Chargement;
use App\Models\Sealed;
use App\Models\VerifiedPurchase;
use App\Models\ChargementItem;
use Illuminate\Support\Facades\Redis;
use Illuminate\Database\Eloquent\Builder;


class StoreChargementJob implements ShouldQueue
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
        sleep(30);
        $request = $this->request;
        $items = $this->request['items'];
        $itemsCollection = collect($items);
        $sortedItems = $itemsCollection->sortBy('code');
        $firstFiveItems = $sortedItems->take(5);
        $concatenatedCodes = $firstFiveItems->pluck('code')->join('');
        $redis_items = Redis::get('items_'.$concatenatedCodes);
        if(!is_null($redis_items))
        {
            $totalWeight = array_reduce($items, fn ($total, $item) => $total + $item['weight'], 0);
            $chargement = Chargement::find($items[0]['chargement_id']);
            $chargement->update([
                'status' => $request['status'],
                'load_quantity' => $totalWeight
            ]);
    
            $success = 0;
    
            foreach ($items as $item) {
    
                $item = (object) $item;
    
                $code = $item->code;
    
                $sealed = Sealed::query()
                    ->where('code', '=', $item->code)
                    ->first();
    
                $verifiedPurchase = VerifiedPurchase::with('items')
                    ->whereHas('items', function (Builder $builder) use ($code) {
                        $builder->where('code', '=', $code);
                    })
                    ->first();
    
                if (!is_null($verifiedPurchase) && !empty($verifiedPurchase)) {
                    if ($verifiedPurchase->storage_id == $item->storage_id) {
                        
                        $isCreated = ChargementItem::updateOrCreate([
                            'chargement_id' => $item->chargement_id,
                            'storage_id' => $item->storage_id,
                            'sealed_id' => $sealed->id,
                        ], [
                            'user_id' => $request['user_id'],
                            'weight' => $item->weight,
                        ]);
    
                        if ($isCreated) {
                            $success++;
                        }
                    }
                }
            }
            Redis::del('items_'.$concatenatedCodes);
        }else{
            StoreChargementJob::dispatch($this->request)->onQueue('chargement');
        }

        // if($chargement->status=='Terminé')
        // {
        //     $chargement_message = new Message(
        //         headers: [],
        //         body: $chargement->toArray(),
        //         key: 'kafka key here'  
        //     );
    
        //     $producer = Kafka::publishOn('chargement')
        //     ->withMessage($chargement_message);
            
        //     $producer->send();

        // }
    }
}
