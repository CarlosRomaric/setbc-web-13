<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use DB;

class Farmer extends Model
{
    use RetrievingByTypeTrait;

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function QuotaFarmers()
    {
        return $this->hasMany(QuotaFarmer::class);
    }

    public function getQuotaFarmers($year_id=null)
    {
    	if(is_null($year_id)){
	    	$data = DB::select("SELECT quota FROM quota_farmers,years
                    WHERE years.id= quota_farmers.year_id AND state=1
                    AND farmer_id='$this->id'");
        }else{
        	
	    	$data = DB::select("SELECT quota FROM quota_farmers,years
                    WHERE years.id= quota_farmers.year_id AND years.id='$year_id'
                    AND farmer_id='$this->id'");
        }
        return isset($data[0]) ? $data[0]->quota+0 : 0;
    }

    public function buyer()
    {
        return $this->belongsTo(Buyer::class);
    }

    public function plot()
    {
        return $this->hasMany(Plot::class);
    }

    public function purchase()
    {
        return $this->hasMany(Purchase::class);
    }

    public function farmer_amount()
    {
       $amount = 0;

       foreach($this->purchase()->get() as $purchase):

            foreach($purchase->purchaseItems()->get() as $purchaseItem):

                $amount += $purchaseItem->amount;

            endforeach;

        endforeach;

        return $amount;
    }

    public function farmer_amount_current_year()
    {
       $amount = 0;
	   $year = new Year;
       foreach($year->where('state','=',1)->first()->purchases()->get() as $purchase):

            foreach($purchase->purchaseItems()->get() as $purchaseItem):

                $amount += $purchaseItem->amount;

            endforeach;

        endforeach;

        return $amount;
    }

    public function totalAmount()
    {
       return $this->purchase()->with('purchaseItems')->get()
            ->reduce(function($total, $item) {
                return $total + ($item->purchaseItems->reduce(function($t, $data) { return $t + $data->amount; }, 0));
            }, 0);
    }

    public function totalPushAmount()
    {
        return $this->purchase()->with('purchaseItems')->get()
            ->reduce(function($total, $item) {
                return $total + $item->amount_push;
            }, 0);
    }

    public function totalAmountQuery($id)
    {
        return DB::select("SELECT SUM(`amount`) as `amount`
                FROM purchase_items,purchases,years
                WHERE purchase_items.purchase_id=purchases.id AND years.id= purchases.year_id AND state=1
                AND farmer_id='$id'")[0]->amount+0;
    }

    public function totalWeigthCorrectQuery($id)
    {
        return DB::select("SELECT SUM(`weight`) as `weight`
                    FROM purchase_items,purchases,years
                    WHERE purchase_items.purchase_id=purchases.id AND years.id= purchases.year_id AND state=1
                    AND farmer_id='$id'")[0]->weight+0;
    
    }

    public function totalPushAmountQuery($id)
    {
        return DB::select("SELECT SUM(`amount_push`) as `amount_push`
                FROM purchases,years
                WHERE years.id= purchases.year_id AND state=1
                AND farmer_id='$id'")[0]->amount_push+0;
    }

}
