<?php

namespace App\Jobs;

use App\Services\Sealed\SealedFormatPolicy;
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
use App\Services\Sealed\SealedUsage;
use Illuminate\Support\Facades\Redis;
use Illuminate\Database\Eloquent\Builder;
use Mail;
use Carbon\Carbon;
use Log;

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
        sleep(15);
        $request = $this->request;
        $user = \App\Models\User::findOrFail($request['user_id']);
        app(SealedFormatPolicy::class)->assertItems($request['items'], $user->agribusiness);
        $items = $this->request['items'];
        $itemsCollection = collect($items);
        $sortedItems = $itemsCollection->sortBy('code');
        $firstFiveItems = $sortedItems->take(5);
        $concatenatedCodes = $firstFiveItems->pluck('code')->join('');
        $redis_items = Redis::get('items_'.$concatenatedCodes);
        if(1==1)
        {
            $totalWeight = array_reduce($items, fn ($total, $item) => $total + $item['weight'], 0);
            // Log::info("total weight");
            // Log::info($totalWeight);

            $chargement = Chargement::find($items[0]['chargement_id']);
            
            // check if the number of items sent are equal to the number of items scanned
            $charged_items_count = count($items);
            $scanned_items_count = Redis::zcard('mag:'.$request['user_id']);
            if($charged_items_count >= $scanned_items_count - ($scanned_items_count*0.25))
            {
                if($request['status']=='Terminé')
                {
                    $chargement->status = $request['status'];
                    $chargement->load_quantity = $totalWeight;
                    $chargement->end_chargement = Carbon::parse(Carbon::now())->format('Ymd H:i');
                    $chargement->updated_at = Carbon::parse(Carbon::now())->format('Ymd H:i');
                    $chargement->save();


                }else{
                    $chargement->update([
                        'status' => $request['status'],
                        'load_quantity' => $totalWeight,
                    ]);
                }


                Redis::del('mag:'.$request['user_id']);

            }else{
                $chargement->update([
                    'status' => 'EN PAUSE',
                    'load_quantity' => $totalWeight
                ]);

                //send email
                $data = [
                    'chargement_id'=>$items[0]['chargement_id'],
                    'scanned_sealeds_count'=>$scanned_items_count,
                    'charged_sealeds_count'=>$charged_items_count,
                    'scanned_sealeds'=>json_encode(Redis::zrange('mag:'.$request['user_id'],0,-1)),
                    'charged_sealeds'=>json_encode($items)
                ];
                Mail::send('emails.others.chargementIssue', ['data' => $data], function($message) {
                    $message->to([
                        'i.fleifel@panelys.com',
                        ])->subject('SNT | Issue with Chargement');
                });
                Redis::del('mag:'.$request['user_id']);
            }



    
            $success = 0;
    

            // Extract all the codes from $items
            $itemCodes = collect($items)->pluck('code')->toArray();
            // Log::info("chargement iteCodes");
            // Log::info(count($itemCodes));

            // Retrieve all sealed items with codes in $itemCodes
            $sealedItems = Sealed::whereIn('code', $itemCodes)->get()->keyBy('code');
            // Log::info("chargement sealeds");
            // Log::info(count($sealedItems));

            // Sacs achetés avant la création de leur lot : le scellé manque en
            // base. Un seul manquant faisait échouer tout le chargement.
            $sealedUsage = app(SealedUsage::class);
            foreach (array_diff(array_unique($itemCodes), $sealedItems->keys()->all()) as $missingCode) {
                $createdSealed = $sealedUsage->findOrCreateForPurchasedCode((string) $missingCode, $user->agribusiness);
                if ($createdSealed) {
                    $sealedItems[$missingCode] = $createdSealed;
                }
            }

            // Retrieve all verified purchases with items having codes in $itemCodes
            $verifiedPurchases = VerifiedPurchase::with('items')
                ->whereHas('items', function (Builder $builder) use ($itemCodes) {
                    $builder->whereIn('code', $itemCodes);
                })
                ->get()
                ->keyBy(function ($purchase) use($itemCodes) {
                    return $purchase->items->pluck('code')->intersect($itemCodes)->first();
                });
            // Log::info("check verified Purchases");
            // Log::info(count($verifiedPurchases));




            foreach($items as $item)
            {

                // Log::info("item");
                // Log::info(json_encode($item));
                $sealed = $sealedItems[$item['code']] ?? null;

                if (is_null($sealed)) {
                    Log::warning("Chargement {$item['chargement_id']} : scellé {$item['code']} absent de la base et d'aucun achat, sac ignoré");
                    continue;
                }

                $item = (object)$item;
                $data = [
                    'chargement_id' => $item->chargement_id,
                    'storage_id' => $item->storage_id,
                    'sealed_id' => $sealed->id,
                    'user_id' => $request['user_id'],
                    'weight' => $item->weight,
                ];

                ChargementItem::updateOrCreate(
                    [
                        'chargement_id' => $data['chargement_id'],
                        'storage_id' => $data['storage_id'],
                        'sealed_id' => $data['sealed_id']
                    ],
                    [
                        'user_id' => $data['user_id'],
                        'weight' => $data['weight']
                    ]
                );
                
            }




            // Filter $items based on conditions and process them
            // $success = collect($items)->filter(function ($item) use ($sealedItems, $verifiedPurchases, $request) {
            //     $item = (object)$item;
            //     $code = $item->code;
                
            //     $sealed = $sealedItems[$code] ?? null;
            //     $verifiedPurchase = $verifiedPurchases[$code] ?? null;

            //     return !is_null($verifiedPurchase) && 
            //         !empty($verifiedPurchase) && 
            //         $verifiedPurchase->storage_id == $item->storage_id &&
            //         !is_null($sealed);
            // })
            // ->map(function ($item) use ($sealedItems, $request) {
            //     $item = (object)$item;
            //     $sealed = $sealedItems[$item->code];
                
            //     return [
            //         'chargement_id' => $item->chargement_id,
            //         'storage_id' => $item->storage_id,
            //         'sealed_id' => $sealed->id,
            //         'user_id' => $request['user_id'],
            //         'weight' => $item->weight,
            //     ];
            // })
            // ->each(function ($data) {
            //     Log::info("data");
            //     Log::info(json_encode($data));
            //     ChargementItem::updateOrCreate(
            //         ['chargement_id' => $data['chargement_id'], 'storage_id' => $data['storage_id'], 'sealed_id' => $data['sealed_id']],
            //         ['user_id' => $data['user_id'], 'weight' => $data['weight']]
            //     );
            // })
            // ->count();



            Redis::del('items_'.$concatenatedCodes);
        }else{
            // StoreChargementJob::dispatch($this->request)->onQueue('chargement');
            Log::info("sealed in redis not found");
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
