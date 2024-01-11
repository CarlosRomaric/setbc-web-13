<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Chargement;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use App\Models\TelescopeEntry;
use Illuminate\Support\Facades\Http;

// Now you can use TelescopeEntry to interact with the telescope_entries table.

class DoubleConfirmChargement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:doubleConfirm {--chargement= : Specify the chargement.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Double check on all the sealeds uploaded for a chargement';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $chargement_reference= $this->option('chargement');
        $chargement= Chargement::whereReference($chargement_reference)->get()->first();
        if(!is_null($chargement))
        {   
            $chargement_items = $chargement->chargementItems;
            if($chargement_items->count()>0)
            {
                $chargement_id = $chargement->id;
                $user = $chargement->chargementItems[0]->user;
                $user_id = $user->id;
                $storage_id = $chargement->chargementItems[0]->storage_id;
                $user_email = $user->email;
                $logs = $this->getLogsOfFromUser($user_email);
                $this->storeLogsInFile($logs);
                $this->call('store:verified',[
                    '--user_id'=>$user_id,
                    '--storage_id'=>$storage_id
                ]);
                sleep(5);
                //calll api of chargement with latest user token
                $token = $this->getLastestUserToken($user);

                //call prepareStoreVerifiedAPI
                $this->callVerifyPurchaseAPI($token);

                $this->call('chargement:sealeds',[
                    '--chargement_id'=>$chargement_id,
                    '--storage_id'=>$storage_id
                ]);
                sleep(5);
                $this->callStoreChargementAPI($token);

                $this->info("Done!");


                // call storeChargementAPI


            }else{
                $this->error("No chargement items linked to $chargement_reference");
            }
 
           
        }else{
            $this->error("Chargement $chargement_reference does not exists");
        }

        return 0;
    }

    public function getLastestUserToken($user)
    {
        $latestAccessToken = $user->createToken('Personal access token', ['*']);
        return $latestAccessToken->accessToken;
    }

    public function getLogsOfFromUser($email)
    {
        $query = TelescopeEntry::where('type', '=', 'request')
                                 ->where('created_at', '>=', Carbon::now()->startOfDay()->format('Y-m-d H:i:s'))
                                ->where('content','LIKE', "%$email%")
                                ->where('content','LIKE','%v1\\\\/purchase\\\\/%')
                                ->orderBy('sequence')
                                ->get();
        return $query;
    }

    public function storeLogsInFile($logs)
    {
        file_put_contents(storage_path('raw_sql_logs.json'),$logs);
    }



    public function callAPI($url,$token,$data)
    {
        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Content-Type' => 'application/json',
            // Add any other custom headers here
        ];

        $response = Http::withHeaders($headers)
            ->post($url, $data);

        if ($response->successful()) {
            $responseData = $response->json();
            $this->info('API request was successful.');
        } else {
            $this->error('API request failed.');
        }

    }


    public function callVerifyPurchaseAPI($token)
    {
        $url = 'http://localhost:8000/api/v1/purchase/store-verified';
        $items = json_decode(file_get_contents(storage_path('store_verified_body.json')));

        $data = [
            'items'=>$items
        ];

        $this->callAPI($url,$token,$data);
    }

    public function callStoreChargementAPI($token)
    {
        $url = "http://localhost:8000/api/v1/demandes-chargements/store";
        $items = json_decode(file_get_contents(storage_path('chargement_body.json')));

        $data = [
            'items'=>$items,
            "status"=>"Terminé"
        ];

        $this->callAPI($url,$token,$data);
        
    }


}
