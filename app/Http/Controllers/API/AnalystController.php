<?php

namespace App\Http\Controllers\API;

use App\Http\Clients\PushClient;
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

        $excludes =  config('testAccounts.agribusinesses');

        $offset = [
            '39ab536c-5793-407c-8c7a-f740d51a23cd'=>76077,
            '40977f08-d058-48f9-920a-2d5a093720ed'=>16850,
            'a26186e2-1b1c-4b81-b90d-dd65ed45a517'=>101725,
            '4426d2f7-68aa-4bbc-b567-600c32d6d955'=>4951
        ];



        if( auth()->user()->isPanelysAgent() OR auth()->user()->isDeveloper())
        {
            $agribusiness = Agribusiness::whereNotIn('id',$excludes)->get();
            $arrayData = [];
            foreach($agribusiness as $agri)
            {
                    $montant_recharge_bank = $this->getMontantRechargeParBank($agri->pos_id);
                    $montant_recharge_pos = $this->getRechargementPos($agri->pos_id);

                    var_dump($montant_recharge_bank);
                    var_dump($montant_recharge_pos);
                    $montant_push = $this->getMontantPush($agri);
                    $montant_total = $this->getMontantTotal($agri);
                    $this->getSoldePush($agri);
                    dd($this->cooperative_solde);
                    
                    $data = [
                        'id'=>$agri->id,
                        'sigle'=>$agri->sigle,
                        'reference'=>$agri->reference,
                        'name'=>$agri->name,
                        'montant_recharge_bank'=>$montant_recharge_bank,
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
                    $data['difference'] = (int)$data['montant_recharge_bank'] + $data['montant_recharge_pos'] - ((int)$data['solde_cooperative'] + (int)$data['solde_delegue'] + (int)$data['montant_push'] - (int)$data['offset']);
                    array_push($arrayData,$data);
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



    public function getRechargementPos($pos_id=null)
    {
        try {
            // Import CSV and collect data
            $data = collect($this->importCsv('app/pos.csv'));
    
            // Check if data is empty
            if ($data->isEmpty()) {
                throw new Exception("CSV data is empty.");
            }
    
            // Filter data by pos_id
            $result = $data->where('pos_id', $pos_id)->first();
    
            // Check if result is found
            if (!$result) {
                throw new Exception("No record found for pos_id: $pos_id");
            }
    
            // Check if total_amount key exists
            if (!isset($result['total_amount'])) {
                throw new Exception("Key 'total_amount' not found in the result.");
            }
    
            // Return the total_amount
            return $result['total_amount'];
        } catch (\Exception $e) {
            // Log the exception message (you can log it to a file or any logging system)
            // For simplicity, we are just returning the error message here
            return 'Error: ' . $e->getMessage();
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

    public function getMontantRechargeParBank($pos_id=null)
    {
        try {
            // Import CSV and collect data
            $data = collect($this->importCsv('app/bank.csv'));
    
            // Check if data is empty
            if ($data->isEmpty()) {
                throw new Exception("CSV data is empty.");
            }
    
            // Filter data by pos_id
            $result = $data->where('pos_id', $pos_id)->first();
    
            // Check if result is found
            if (!$result) {
                throw new Exception("No record found for pos_id: $pos_id");
            }
    
            // Check if total_amount key exists
            if (!isset($result['total_amount'])) {
                throw new Exception("Key 'total_amount' not found in the result.");
            }
    
            // Get the total_amount
            $total_amount = $result['total_amount'];
    
            return $total_amount;
        } catch (\Exception $e) {
            // Log the exception message (you can log it to a file or any logging system)
            // For simplicity, we are just returning the error message here
            dd('Error: ' . $e->getMessage());
        }
    }





    public function importCsv($path)
    {
        $result = [];
    
        // Open the CSV file for reading
        $csvFile = fopen(storage_path($path), 'r');
    
        if ($csvFile !== false) {
            // Get the header line
            $header = fgetcsv($csvFile, 0, ';');
    
            // Read each line of the CSV file
            while (($row = fgetcsv($csvFile, 0, ';')) !== false) {
                $result[] = array_combine($header, $row);
            }
    
            // Close the CSV file
            fclose($csvFile);
        } else {
            echo "Failed to open CSV file.";
        }
    
        return $result;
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
        $this->agribusinessSolde($agri);
    }




    private function agribusinessSolde($agri)
    {

        $this->solde_delegue = 0;

        $object_solde = $this->getSolde($agri);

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


    public function getSolde($agri): ?object
    {
        $pushClient = new PushClient();
        $data = [
            "posId" => (string) $agri->pos_id,
            "username" => ""
        ];

        return $pushClient->getSoldOfVirtualAccount($data);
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
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        $this->token = json_decode($resp)->access_token ?? '';
        return $this->token;

    }

}
