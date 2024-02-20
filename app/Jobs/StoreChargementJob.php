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
            
            //check if the number of items sent are equal to the number of items scanned
            $charged_items_count = count($items);
            $scanned_items_count = Redis::zcard('mag:'.$request['user_id']);
            if($charged_items_count >= $scanned_items_count - ($scanned_items_count*0.25))
            {
                if($request['status']=='Terminé')
                {
                    $chargement->update([
                        'status' => $request['status'],
                        'load_quantity' => $totalWeight,
                        'end_chargement'=> Carbon::parse(Carbon::now())->format('Y-m-d H:i:s')
                    ]);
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
                        ])->subject('SETBC | Issue with Chargement');
                });
                Redis::del('mag:'.$request['user_id']);
            }



    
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
