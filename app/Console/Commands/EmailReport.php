<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItems;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Log;
use DB;
use Mail;

class EmailReport extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'email:report';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->token = '';
        $this->solde_delegue = 0;
        $this->cooperative_solde = 0;
        $this->total_rechargement = [];
        $this->fullPath = '';
    }



    public function handle()
    {
        $excludes = [
            '0035f6f0-b029-4d9d-9827-92ad2ebfa2cd',
            '0efb32ed-1ccd-44f6-8d34-f6251ee2ac78',
            '1a5a4bbe-a6ec-461c-beeb-13390e72bb61',
            '32b23d6b-654c-435a-a53c-9d0d0373a3d2',
            '341ed3b5-ff28-43f6-a7b1-ea7bee1c19b9',
            '3cc8a74d-f981-4725-8149-1e0cdb1f1437',
            '8ed6764a-d5c3-43c3-bb99-2f2d12630898',
            'c0a948f2-201a-4099-a33d-47043a593ba4',
            'c4369742-5bed-42ab-9405-784da41f3a71',
            'e83a8928-1597-4d0f-8bb4-172c3710f0e1',
            'ffd5fa14-7b6b-4e69-9983-d235deb4985d',
            'e2791476-0656-42d4-94d8-d268c5bfd5d8',
            '13f9a7b7-acf6-40a9-b061-568b3f620e9a'
        ];

        $offset = [
            '39ab536c-5793-407c-8c7a-f740d51a23cd'=>196077,
            '40977f08-d058-48f9-920a-2d5a093720ed'=>16850,
            'a26186e2-1b1c-4b81-b90d-dd65ed45a517'=>101725
        ];

        $agribusiness = Agribusiness::whereNotIn('id',$excludes)->get();
        $this->getTotalAmountForPosIds($agribusiness->pluck('pos_id')->toArray());
        $arrayData = [];
        foreach($agribusiness as $agri)
        {
            if(array_key_exists($agri->pos_id,$this->total_rechargement))
            {
                $montant_recharge = $this->total_rechargement[$agri->pos_id];
                $montant_push = $this->getMontantPush($agri);
                $montant_total = $this->getMontantTotal($agri);
                $cooperative_solde = $this->getSoldePush($agri);
                $data = [
                    'id'=>$agri->id,
                    'sigle'=>$agri->sigle,
                    'reference'=>$agri->reference,
                    'name'=>$agri->name,
                    'montant_recharge'=>$montant_recharge,
                    'transactions'=>$this->getTransactions($agri),
                    'montant_push'=>$montant_push,
                    'montant_espece'=>$montant_total-$montant_push,
                    'montant_total'=>$montant_total,
                    'solde_cooperative'=>str_replace(" ",'',$this->cooperative_solde),
                    'solde_delegue'=>$this->solde_delegue,
                    'volume'=>$this->getVolume($agri),
                    'offset'=> array_key_exists($agri->id,$offset) ? $offset[$agri->id] : 0,                  
                ];
                $data['difference'] = (int)$data['montant_recharge'] - ((int)$data['solde_cooperative'] + (int)$data['solde_delegue'] + (int)$data['montant_push'] - (int)$data['offset']);

    
                array_push($arrayData,$data);
            }else{
                $montant_push = $this->getMontantPush($agri);
                $montant_total = $this->getMontantTotal($agri);
                $cooperative_solde = $this->getSoldePush($agri);
                $data = [
                    'id'=>$agri->id,
                    'sigle'=>$agri->sigle,
                    'reference'=>$agri->reference,
                    'name'=>$agri->name,
                    'montant_recharge'=>'NAN',
                    'transactions'=>$this->getTransactions($agri),
                    'montant_push'=>$montant_push,
                    'montant_espece'=>$montant_total-$montant_push,
                    'montant_total'=>$montant_total,
                    'solde_cooperative'=>$this->cooperative_solde,
                    'solde_delegue'=>$this->solde_delegue,
                    'volume'=>$this->getVolume($agri),
                    'offset'=>0                  
                ];
                $data['difference'] = 'NAN';

    
                array_push($arrayData,$data);
            }

        }

        $csvContent = '';
        if (!empty($arrayData)) {
            // Write CSV header
            $csvContent .= implode(',', array_keys($arrayData[0])) . "\n";
        
            // Write each row
            foreach ($arrayData as $row) {
                $csvContent .= implode(',', $row) . "\n";
            }
        }
        
        // Generate a unique filename
        $filename = 'data_' . time() . '.csv';
        
        // Store the CSV content in a temporary file
        $filePath = 'temp/' . $filename;
        Storage::put($filePath, $csvContent);
        
        // Get the full path of the stored file
        $this->fullPath = Storage::path($filePath);
        return $this->sendEmail();




        


    }

    public function getTotalAmountForPosIds($pos_ids)
    {
        try {
            // Create a comma-separated list of placeholders for the IN clause
            $pos_id_placeholders = implode(',', array_fill(0, count($pos_ids), '?'));

            // SQL query to get the sum of amount from t_va_transaction with sens='c' for multiple POS IDs
            $query = "
                SELECT p.id AS pos_id, SUM(vt.amount) AS total_amount
                FROM t_pos AS p
                JOIN t_pos_employee AS pe ON p.id = pe.pos_id
                JOIN t_virtual_account AS va ON pe.virtual_account_id = va.id
                JOIN t_va_transaction AS vt ON va.`number` = vt.account_va
                WHERE p.id IN ($pos_id_placeholders)
                AND vt.sens = 'C'
                AND vt.creation_date >='2023-06-12 00:00:00'
                AND vt.transaction_type = 12
                GROUP BY p.id
            ";

            // Use Laravel's DB facade to execute the query
            $results = DB::connection('mysql_push')->select($query, $pos_ids);

            if ($results) {
                foreach ($results as $result) {
                    $this->total_rechargement[$result->pos_id] = $result->total_amount;
                }
            } else {
                Log::info("No records found for the specified POS IDs with sens=\'c\'");
            }
        } catch (\Exception $e) {
            // Handle exceptions and return an error response
            Log::info(json_encode($e));
        }
    }

    public function getTransactions($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::where('created_at','>=','2023-06-12 00:00:00')->whereIn('user_id',$users)->count();
        return $purchases;
    }

    public function getMontantPush($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::where('created_at','>=','2023-06-12 00:00:00')->whereIn('user_id',$users)->sum('amount_push');
        return $purchases;
    }

    public function getMontantEspece($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::where('created_at','>=','2023-06-12 00:00:00')->whereIn('user_id',$users)->sum('amount_push');
        return $purchases;
    }

    public function getMontantTotal($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::where('created_at','>=','2023-06-12 00:00:00')->whereIn('user_id',$users)->get();
        $total = 0;
        foreach ($purchases as $purchase) {
            $total = $total + $purchase->purchaseItems->sum('amount');
        }
        return $total;
    }

    public function getVolume($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::where('created_at','>=','2023-06-12 00:00:00')->whereIn('user_id',$users)->get();
        $total = 0;
        foreach ($purchases as $purchase) {
            $total = $total + $purchase->purchaseItems->sum('weight');
        }
        return $total;
    }

    public function getSoldePush($agri)
    {
        return $this->agribusinessSolde($agri);
    }




    private function agribusinessSolde($agri)
    {
        if($this->token=='')
        {
            $token = $this->getToken();
        }else{
            $token = $this->token;
        }

        $this->solde_delegue = 0;

        $object_solde = $this->getSolde($token,$agri);

    	if (!is_null($object_solde) && is_array($object_solde->object)) {
        	foreach ($object_solde->object as $data) {
        		if ($data->isManager) {
            		$this->cooperative_solde = format_amount($data->balance);
            	}else{
                    $this->solde_delegue += $data->balance;
                }
        	}
        }

    }


    public function getSolde($token,$agri)
    {
    	$url = config('panelys-push.host')."/api/partner/getVirtualAccountSold";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Authorization: Bearer $token",
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = '{"posId":'.$agri->pos_id.',"username":""}';

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }


    public function getToken()
    {
        $username = '';
        $password = '';

        $username = config('panelys-push.username');
        $password = config('panelys-push.password');

    	if ($username == '' || $password == '')
        	return false;

        $url = config('panelys-push.host')."/api/users/signin";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = <<<DATA
        {
        "username": "$username",
        "password": "$password"
        }
        DATA;

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, false);

        $resp = curl_exec($curl);
        curl_close($curl);

        $this->token = json_decode($resp)->access_token ?? '';
        return $this->token;
        
    }

    public function sendEmail()
    {
        $data = [

        ];

        Mail::send('emails.others.dailyReport', ['data' => $data], function($message) {
            $message->to([
                'i.fleifel@panelys.com',
                ])->subject('SETBC | Rapport Quotidien');
            $message->attach($this->fullPath);
        });
    }
}
