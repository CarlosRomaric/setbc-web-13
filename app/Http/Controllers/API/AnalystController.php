<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItems;
use App\Models\PaiementFailed;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;
use Log;
use DB;
class AnalystController extends Controller
{
    /**
     * YearController constructor.
     */
    public function __construct()
    {
        // $this->middleware('auth:api');
        $this->token = '';
        $this->solde_delegue = 0;
        $this->cooperative_solde = 0;
        $this->total_rechargement = [];

    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request)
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
            '39ab536c-5793-407c-8c7a-f740d51a23cd'=>76077,
            '40977f08-d058-48f9-920a-2d5a093720ed'=>16850,
            'a26186e2-1b1c-4b81-b90d-dd65ed45a517'=>101725,
            '4426d2f7-68aa-4bbc-b567-600c32d6d955'=>4951
        ];



        if( auth()->user()->isPanelysAgent() OR auth()->user()->isDeveloper())
        {
            $agribusiness = Agribusiness::whereNotIn('id',$excludes)->get();
            $this->getTotalAmountForPosIds($agribusiness->pluck('pos_id')->toArray());
            $arrayData = [];
            foreach($agribusiness as $agri)
            {
                if(array_key_exists($agri->pos_id,$this->total_rechargement))
                {
                    $montant_recharge = $this->total_rechargement[$agri->pos_id];
                    $montant_push = $this->getMontantPush($agri);
                    $montant_recharge_pos = $this->getRechargementPos($agri);
                    $montant_total = $this->getMontantTotal($agri);
                    $cooperative_solde = $this->getSoldePush($agri);
                    $data = [
                        'id'=>$agri->id,
                        'sigle'=>$agri->sigle,
                        'reference'=>$agri->reference,
                        'name'=>$agri->name,
                        'montant_recharge'=>$montant_recharge,
                        'montant_recharge_pos'=>$montant_recharge_pos,
                        'transactions'=>$this->getTransactions($agri),
                        'montant_push'=>$montant_push,
                        'montant_espece'=>$montant_total-$montant_push,
                        'montant_total'=>$montant_total,
                        'solde_cooperative'=>str_replace(" ",'',$this->cooperative_solde),
                        'solde_delegue'=>$this->solde_delegue,
                        'volume'=>$this->getVolume($agri),
                        'paiement_en_attentes'=>$this->getPaiementEnAttent($agri),
                        'offset'=> array_key_exists($agri->id,$offset) ? $offset[$agri->id] : 0,                  
                    ];
                    $data['difference'] = (int)$data['montant_recharge'] + $data['montant_recharge_pos'] - ((int)$data['solde_cooperative'] + (int)$data['solde_delegue'] + (int)$data['montant_push'] - (int)$data['offset']);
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
            $fullPath = Storage::path($filePath);
            
            // Download the CSV file
            return Response::download($fullPath, $filename, ['Content-Type' => 'text/csv']);




        }else{
            return response()->json([
                'status'=>'ko',
                'data'=>'invalid key'
            ]);
        }


    }



public function getRechargementPos($agri)
{
    try {
        // Create a comma-separated list of placeholders for the IN clause
        $pos_ids = implode(',', [$agri->pos_id]);
        
        // SQL query to get the sum of amount from t_va_transaction with sens='c' for multiple POS IDs
        $query = "
            SELECT p.id AS pos_id, SUM(vt.amount) AS total_amount
            FROM t_pos AS p
            JOIN t_pos_employee AS pe ON p.id = pe.pos_id
            JOIN t_virtual_account AS va ON pe.virtual_account_id = va.id
            JOIN t_va_transaction AS vt ON va.`number` = vt.account_va
            WHERE p.id IN ($pos_ids)
            AND vt.sens = 'C'
            AND vt.creation_date >='2023-06-12 00:00:00'
            AND vt.transaction_type = 8
            AND vt.label = 'TRANSFER DEALER VERS COOPERATIVE'
            GROUP BY p.id
        ";

        // Use Laravel's DB facade to execute the query with bindings
        $results = DB::connection('mysql_push')->select($query);

        if (!empty($results)) {
            return $results[0]->total_amount;
        } else {
            Log::info("No records found for the specified POS IDs with sens='C'");
        }
    } catch (\Exception $e) {
        // Handle exceptions and return an error response
        Log::info(json_encode($e));
    }
}



    public function getPaiementEnAttent($agri)
    {
        return PaiementFailed::query()
	    	->where('status','=','IMPAYE')
    		->whereHas('user', function($query) use ($agri) {
    			$query->where('agribusiness_id', '=', $agri->id);
    		})
    		->sum('amount');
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





    public function importCsv()
    {

        // Open the CSV file for reading
        $csvFile = fopen(storage_path('app/rechargements.csv'), 'r');

        if ($csvFile !== false) {
            // Read each line of the CSV file
            while (($row = fgetcsv($csvFile, 0, ';')) !== false) {
                // Extract the 'id' and 'amount' from the current row
                $id = str_replace('.0','',trim($row[15]));

                $amount = floatval(str_replace(array(',', ' '), '', $row[5])); // Remove commas and spaces, and convert to float

                // Check if the 'id' is already in the associative array, and update the total amount
                if (array_key_exists($id, $this->total_rechargement)) {
                    $this->total_rechargement[$id] += $amount;
                } else {
                    // If 'id' is not in the associative array, create a new entry with the 'amount'
                    $this->total_rechargement[$id] = $amount;
                }
            }

            // Close the CSV file
            fclose($csvFile);

        } else {
            echo "Failed to open CSV file.";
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

}