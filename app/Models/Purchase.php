<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use DB;

class Purchase extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    protected function serializeDate(DateTimeInterface $date)
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function purchaseItems()
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function year()
    {
        return $this->belongsTo(Year::class);
    }

    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where('reference', 'like', '%'.$search.'%');
            $query->orWhere('created_at', 'like', '%'.$search.'%');
            $query->orWhereHas('user', function (Builder $builder) use ($search) {
                $builder->where('lastname', 'like', '%'.$search.'%');
                $builder->orWhere('firstname', 'like', '%'.$search.'%');
                $builder->orWhere('email', 'like', '%'.$search.'%');
                $builder->orWhere('phone', 'like', '%'.$search.'%');
                $builder->orWhere('username', 'like', '%'.$search.'%');
            });
            $query->orWhereHas('farmer', function (Builder $builder) use ($search) {
                $builder->where('identifier', 'like', '%'.$search.'%');
                $builder->where('lastname', 'like', '%'.$search.'%');
                $builder->orWhere('firstname', 'like', '%'.$search.'%');
                $builder->orWhere('civility', 'like', '%'.$search.'%');
                $builder->orWhere('phone', 'like', '%'.$search.'%');
                $builder->orWhere('birthday', 'like', '%'.$search.'%');
                $builder->orWhere('birth_place', 'like', '%'.$search.'%');
                $builder->orWhere('residence', 'like', '%'.$search.'%');
                $builder->orWhere('delegation', 'like', '%'.$search.'%');
            });
        });
    }

    public function scopeFromYear($query, array $filters)
    {
        $query->when($filters['year_id'] ?? null, function ($query, $yearId) {
			if (is_null($yearId)) {
            	$lastYear = Year::where('state', 1)->first();
            	if (!$lastYear) {
                	$yearId = $lastYear->id;
            	}
       		}
        	$query->where('year_id', '=', $yearId);
        });
    }

	public static function statPurchaseWeightByMonth($month,$year,$agribuisness_id=null,$delegation_id=null){


    	if(is_null(session()->get('year_id'))){

	    	if(!is_null($agribuisness_id)){
				return (DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id
        	                    AND users.id=purchases.user_id AND users.agribusiness_id = '$agribuisness_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0)/1000;
        	}elseif(!is_null($delegation_id) && $delegation_id!=""){
				return (DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,agribusinesses WHERE purchase_items.purchase_id=purchases.id
                	            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='$delegation_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0)/1000;
        	}else{
				return (DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0)/1000;
     	   }
        }else{

	    	if(!is_null($agribuisness_id)){
				return (DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id AND purchases.year_id='".session()->get('year_id')."'
        	                    AND users.id=purchases.user_id AND users.agribusiness_id = '$agribuisness_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0)/1000;
        	}elseif(!is_null($delegation_id) && $delegation_id!=""){
				return (DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users,agribusinesses WHERE purchase_items.purchase_id=purchases.id AND purchases.year_id='".session()->get('year_id')."'
                	            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='$delegation_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0)/1000;
        	}else{
				return (DB::select("SELECT SUM(`weight`) as total_weight FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id AND purchases.year_id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0)/1000;
     	   }

        }

    }


	public static function statPurchaseAmountByMonth($month,$year,$agribuisness_id=null,$delegation_id=null){


    	if(is_null(session()->get('year_id'))){

	    	if(!is_null($agribuisness_id)){
				return (DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id
        	                    AND users.id=purchases.user_id AND users.agribusiness_id = '$agribuisness_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_amount+0);
        	}elseif(!is_null($delegation_id) && $delegation_id!=""){
				return (DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,agribusinesses WHERE purchase_items.purchase_id=purchases.id
                	            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='$delegation_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_amount+0);
        	}else{
				return (DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_amount+0);
     	   }
        }else{

	    	if(!is_null($agribuisness_id)){
				return (DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id AND purchases.year_id='".session()->get('year_id')."'
        	                    AND users.id=purchases.user_id AND users.agribusiness_id = '$agribuisness_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_amount+0);
        	}elseif(!is_null($delegation_id) && $delegation_id!=""){
				return (DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users,agribusinesses WHERE purchase_items.purchase_id=purchases.id AND purchases.year_id='".session()->get('year_id')."'
                	            AND users.id=purchases.user_id AND users.agribusiness_id = agribusinesses.id AND agribusinesses.delegation_id='$delegation_id' AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_weight+0);
        	}else{
				return (DB::select("SELECT SUM(`amount`) as total_amount FROM purchase_items,purchases,users WHERE purchase_items.purchase_id=purchases.id AND purchases.year_id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND MONTH(purchases.created_at)='$month' AND YEAR(purchases.created_at)='$year' ")[0]->total_amount+0);
     	   }

        }

    }

	public static function statPurchaseWeightByDelegation(){

    	if(is_null(session()->get('year_id'))){
	    	 $data = DB::select("SELECT SUM(`weight`) as total_weight,delegation_name FROM purchase_items,purchases,users,agribusinesses,delegations,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.state=1
                            AND users.id=purchases.user_id AND users.agribusiness_id=agribusinesses.id AND agribusinesses.delegation_id = delegations.id GROUP BY delegation_name ");
        }else{
	    	 $data = DB::select("SELECT SUM(`weight`) as total_weight,delegation_name FROM purchase_items,purchases,users,agribusinesses,delegations,years WHERE purchase_items.purchase_id=purchases.id AND  purchases.year_id= years.id AND years.id='".session()->get('year_id')."'
                            AND users.id=purchases.user_id AND users.agribusiness_id=agribusinesses.id AND agribusinesses.delegation_id = delegations.id GROUP BY delegation_name ");
        }

    	 return $data;
    }


}
