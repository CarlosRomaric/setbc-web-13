<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use App\Models\Agribusiness;
use App\Models\Purchase;
use App\Models\PurchaseItems;
use Illuminate\Support\Facades\Response;
use Illuminate\Support\Facades\Storage;

class AnalystController extends Controller
{
    /**
     * YearController constructor.
     */
    public function __construct()
    {
        // $this->middleware('auth:api');
        $this->token = '';
    }

    /**
     * @param Request $request
     * @return JsonResponse
     */
    public function index(Request $request)
    {
        if($request->key == '123panleys')
        {
            $agribusiness = Agribusiness::all();
            $arrayData = [];
            foreach($agribusiness as $agri)
            {
                $montant_push = $this->getMontantPush($agri);
                $montant_total = $this->getMontantTotal($agri);
                $data = [
                    'id'=>$agri->reference,
                    'name'=>$agri->sigle,
                    'transactions'=>$this->getTransactions($agri),
                    'montant_push'=>$montant_push,
                    'montant_espece'=>$montant_total-$montant_push,
                    'montant_total'=>$montant_total,
                    'solde_push'=>$this->getSoldePush($agri),
                    'volume'=>$this->getVolume($agri),
                ];
    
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

    public function getTransactions($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->count();
        return $purchases;
    }

    public function getMontantPush($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->sum('amount_push');
        return $purchases;
    }

    public function getMontantEspece($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->sum('amount_push');
        return $purchases;
    }

    public function getMontantTotal($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->get();
        $total = 0;
        foreach ($purchases as $purchase) {
            $total = $total + $purchase->purchaseItems->sum('amount');
        }
        return $total;
    }

    public function getVolume($agri)
    {
        $users = $agri->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->get();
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
        if($this->token='')
        {
            $token = $this->getToken();
        }else{
            $token = $this->token;
        }
        $object_solde = $this->getSolde($token,$agri);

    	if (!is_null($object_solde) && is_array($object_solde->object)) {
        	foreach ($object_solde->object as $data) {
        		if ($data->isManager) {
            		return format_amount($data->balance);
            	}
        	}
        }

    	return 0;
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
