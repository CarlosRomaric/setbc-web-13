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
        
        $years = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
    
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $years->purchases()->whereYear('created_at',$year)->whereMonth('created_at',$month)->get()->reduce(function ($total, $purchase) use ($month,$year,$years) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight;
                }, 0));
            }, 0);

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($month,$year,$years){
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$years->id)->whereYear('created_at',$year)->whereMonth('created_at',$month)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($month,$year,$years) {
                return $total + $users->purchases()->where('year_id',$years->id)->whereYear('created_at',$year)->whereMonth('created_at',$month)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight;
                    }, 0));
                }, 0);
            }, 0);
        }

    }


	public static function statPurchaseAmountByMonth($month,$year,$agribuisness_id=null,$delegation_id=null){
    	    
        $years = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));
    
        if(auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()){

            return $years->purchases()->whereYear('created_at',$year)->whereMonth('created_at',$month)->get()->reduce(function ($total, $purchase) use ($month,$year,$years) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);

        }elseif(auth()->user()->type=='DELEGATION'){

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($month,$year,$years){
                return $total + $agribusiness->users->reduce(function ($total, $users) {
                    return $total + $users->purchases()->where('year_id',$years->id)->whereYear('created_at',$year)->whereMonth('created_at',$month)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->amount;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        }else{
            
            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($month,$year,$years) {
                return $total + $users->purchases()->where('year_id',$years->id)->whereYear('created_at',$year)->whereMonth('created_at',$month)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->amount;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

	public static function statPurchaseWeightByDelegation(){

        $years = (session()->get('year_id') === 0 || is_null(session()->get('year_id')) ) ? Year::where([['state',1],['speculation_id',Speculation::where('speculation_name','Cacao')->first()->id]])->first() :  Year::find(session()->get('year_id'));

        $data = DB::table('purchase_items')
        ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
        ->join('users', 'users.id', '=', 'purchases.user_id')
        ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
        ->join('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
        ->where('year_id',$years->id)
        ->select('delegations.delegation_name as delegation_name', DB::raw('SUM(purchase_items.weight) as total_weight'))
        ->groupBy('delegations.delegation_name')
        ->get();

    	 return $data;
    }


}
