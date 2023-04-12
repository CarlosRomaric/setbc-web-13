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
        $year = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
        $data = QuotaFarmer::where([['farmer_id',$this->id],['year_id',$year->id]])->get();
       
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
       $farmer=Farmer::find($id);

        return $farmer->purchases->reduce(function ($total, $purchase) {
            return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
        }, 0);
    }

    
    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function totalWeigthCorrectQuery($id)
    {
        $farmer=Farmer::find($id);
 
         return $farmer->purchases->reduce(function ($total, $purchase) {
             return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                     return $t + $item->weight;
                 }, 0));
         }, 0);
    
    }

    public function totalPushAmountQuery($id)
    {
        $farmer=Farmer::find($id);
        
        return $farmer->purchase()->with('purchaseItems')->get()
            ->reduce(function($total, $item) {
                return $total + $item->amount_push;
            }, 0);
    }

}
