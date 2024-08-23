<?php

namespace App\Models;
use App\Http\Clients\PushClient;
use Exception;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Analytics extends Model
{
    use HasFactory;

    public $cooperative_solde = 0;
    public $solde_delegue = 0;
    public $rechargement_bank=0;
    public $rechargement_pos=0;
    public $montant_push = 0;

    public $offsetList = [
        '39ab536c-5793-407c-8c7a-f740d51a23cd'=>76077,
        '40977f08-d058-48f9-920a-2d5a093720ed'=>16850,
        'a26186e2-1b1c-4b81-b90d-dd65ed45a517'=>101725,
        '4426d2f7-68aa-4bbc-b567-600c32d6d955'=>4951
    ];

    public $offset = 0;

    protected $table = 'agribusinesses';


    public function cooperative()
    {
        return $this->belongsTo(Agribusiness::class,'reference','reference');
    }


    public function getSoldeCooperativeAttribute()
    {
        $this->agribusinessSolde();
        return $this->cooperative_solde;
    }

    public function getSoldeDeleguesAttribute()
    {
        return $this->solde_delegue;
    }

    public function getRechargementBankAttribute()
    {
        $this->getMontantRechargeParBank();
        return $this->rechargement_bank;
    }

    public function getRechargementPosAttribute()
    {
        $this->getRechargementPos();
        return $this->rechargement_pos;
    }

    public function getMontantPushAttribute()
    {
        $users = Agribusiness::find($this->id)->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->sum('amount_push');
        $this->montant_push = $purchases;
        return $purchases;
    }

    public function getMontantEspeceAttribute()
    {
        return $this->getMontantTotalAttribute() - $this->getMontantPushAttribute();
    }
    

    public function getMontantTotalAttribute()
    {
        $users = Agribusiness::find($this->id)->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->get();
        $total = 0;
        foreach ($purchases as $purchase) {
            $total = $total + $purchase->purchaseItems->sum('amount');
        }
        return $total;
    }

    public function getPaiementEnAttenteAttribute()
    {
        return PaiementFailed::query()
	    	->where('status','=','IMPAYE')
    		->whereHas('user', function($query) {
    			$query->where('agribusiness_id', '=', $this->id);
    		})
    		->sum('amount');
    }

    public function getDifferenceAttribute()
    {
        // Debugging: Output values before calculation
        $rechargement_bank = isset($this->rechargement_bank) ? (int)$this->rechargement_bank : 0;
        $rechargement_pos = isset($this->rechargement_pos) ? (int)$this->rechargement_pos : 0;
        $cooperative_solde = isset($this->cooperative_solde) ? (int)$this->cooperative_solde : 0;
        $solde_delegue = isset($this->solde_delegue) ? (int)$this->solde_delegue : 0;
        $montant_push = isset($this->montant_push) ? (int)$this->montant_push : 0;
        $offset = isset($this->offset) ? (int)$this->offset : 0;
    
        // Log or output the values for debugging
        \Log::info("Rechargement Bank: $rechargement_bank");
        \Log::info("Rechargement POS: $rechargement_pos");
        \Log::info("Cooperative Solde: $cooperative_solde");
        \Log::info("Solde Delegue: $solde_delegue");
        \Log::info("Montant Push: $montant_push");
        \Log::info("Offset: $offset");
    
        return ($rechargement_bank + $rechargement_pos) - ($cooperative_solde + $solde_delegue + $montant_push - $offset);
    }

    public function getOffsetAttribute()
    {
        $this->offset =  array_key_exists($this->id,$this->offsetList) ? $this->offsetList[$this->id] : 0;

        return $this->offset;
    }


    public function getStatusAttribute()
    {
        if($this->getDifferenceAttribute()==0)
        {
            return true;
        }else{
            return false;
        }
    }


    public function getTransactionsAttribute()
    {
        $users = Agribusiness::find($this->id)->users->pluck('id');
        $purchases = Purchase::whereIn('user_id',$users)->count();
        return $purchases;
    }



    ////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////





    private function agribusinessSolde()
    {

        $this->solde_delegue = 0;

        $object_solde = $this->getSolde();

    	if (!is_null($object_solde) && is_array($object_solde->object)) {
        	foreach ($object_solde->object as $data) {
        		if ($data->isManager) {
            		$this->cooperative_solde = $data->balance;
            	}else{
                    $this->solde_delegue += $data->balance;
                }
        	}
        }

    }

    public function getSolde(): ?object
    {
        $pushClient = new PushClient();
        $data = [
            "posId" => (string) $this->pos_id,
            "username" => ""
        ];

        return $pushClient->getSoldOfVirtualAccount($data);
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

    public function getMontantRechargeParBank()
    {
        try {
            // Import CSV and collect data
            $data = collect($this->importCsv('app/bank.csv'));
    
            // Check if data is empty
            if ($data->isEmpty()) {
                throw new Exception("CSV data is empty.");
            }
    
            // Filter data by pos_id
            $result = $data->where('pos_id', $this->pos_id)->first();
    
            // Check if result is found
            if (!$result) {
                throw new Exception("No record found for pos_id: $this->pos_id");
            }
    
            // Check if total_amount key exists
            if (!isset($result['total_amount'])) {
                throw new Exception("Key 'total_amount' not found in the result.");
            }
    
            // Get the total_amount
            $total_amount = $result['total_amount'];

            $this->rechargement_bank = $total_amount;
            return $this->rechargement_bank;

        } catch (\Exception $e) {
            // Log the exception message (you can log it to a file or any logging system)
            // For simplicity, we are just returning the error message here
            // dd('Error: ' . $e->getMessage());
            return 0;
        }
    }

    public function getRechargementPos()
    {
        try {
            // Import CSV and collect data
            $data = collect($this->importCsv('app/pos.csv'));
    
            // Check if data is empty
            if ($data->isEmpty()) {
                throw new Exception("CSV data is empty.");
            }
    
            // Filter data by pos_id
            $result = $data->where('pos_id', $this->pos_id)->first();
    
            // Check if result is found
            if (!$result) {
                throw new Exception("No record found for pos_id: $this->pos_id");
            }
    
            // Check if total_amount key exists
            if (!isset($result['total_amount'])) {
                throw new Exception("Key 'total_amount' not found in the result.");
            }
            
            $this->rechargement_pos = $result['total_amount'];
            return $this->rechargement_pos;
        } catch (\Exception $e) {
            // Log the exception message (you can log it to a file or any logging system)
            // For simplicity, we are just returning the error message here
            return 'Error: ' . $e->getMessage();
        }
    }
}
