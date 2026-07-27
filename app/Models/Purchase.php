<?php

namespace App\Models;

use App\Actions\GetSelectedYear;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class Purchase extends Model
{
    /**
     * Les deux canaux de paiement possibles (colonne payment_method).
     *
     * L'argent arrive toujours d'abord sur le compte PUSH du producteur ; il y
     * reste (PUSH) ou part vers son compte Mobile Money confirmé (MOBILE_MONEY).
     * Ces constantes sont la source unique des valeurs écrites en base : la
     * migration ne pose pas de contrainte CHECK (syntaxe trop dépendante du
     * moteur), c'est donc ici qu'on tient la liste.
     */
    public const PAYMENT_PUSH = 'PUSH';
    public const PAYMENT_MOBILE_MONEY = 'MOBILE_MONEY';

    /** @return array<int, string> */
    public static function paymentMethods(): array
    {
        return [self::PAYMENT_PUSH, self::PAYMENT_MOBILE_MONEY];
    }

    protected $appends = ['purchase_type'];

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($purchase) {
            foreach ($purchase->verifiedPurchase as $verifiedPurchase) {
                $verifiedPurchase->items()->delete();
                $verifiedPurchase->delete();
            }
        });
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function paiementFaileds()
    {
        return $this->hasMany(PaiementFailed::class, 'reference', 'reference');
    }

    public function getPurchaseTypeAttribute()
    {
        if ($this->depotventes()->exists()) {
            return "depotvente";
        } else {
            $amount_push = $this->amount_push;
            $total_purchase_items = $this->purchaseItems->sum('amount');
            if ($amount_push == $total_purchase_items) {
                return "total";
            } else {
                return "mixte";
            }
        }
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

    public function verifiedPurchase()
    {
        return $this->hasMany(VerifiedPurchase::class);
    }

    public function scopeFilter($query, array $filters)
    {
        $query->when($filters['search'] ?? null, function ($query, $search) {
            $query->where('reference', 'like', '%' . $search . '%');
            $query->orWhere('created_at', 'like', '%' . $search . '%');
            $query->orWhereHas('user', function (Builder $builder) use ($search) {
                $builder->where('lastname', 'like', '%' . $search . '%');
                $builder->orWhere('firstname', 'like', '%' . $search . '%');
                $builder->orWhere('email', 'like', '%' . $search . '%');
                $builder->orWhere('phone', 'like', '%' . $search . '%');
                $builder->orWhere('username', 'like', '%' . $search . '%');
            });
            $query->orWhereHas('farmer', function (Builder $builder) use ($search) {
                $builder->where('identifier', 'like', '%' . $search . '%');
                $builder->where('lastname', 'like', '%' . $search . '%');
                $builder->orWhere('firstname', 'like', '%' . $search . '%');
                $builder->orWhere('civility', 'like', '%' . $search . '%');
                $builder->orWhere('phone', 'like', '%' . $search . '%');
                $builder->orWhere('birthday', 'like', '%' . $search . '%');
                $builder->orWhere('birth_place', 'like', '%' . $search . '%');
                $builder->orWhere('residence', 'like', '%' . $search . '%');
                $builder->orWhere('delegation', 'like', '%' . $search . '%');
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

    public static function statPurchaseWeightByMonth($month, $year, $agribuisness_id = null, $delegation_id = null)
    {
        $selectYear = (new GetSelectedYear())->run();

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $selectYear->purchases()->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) use ($month, $year, $selectYear) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->weight / 1000;
                }, 0));
            }, 0);

        } elseif (auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($month, $year, $selectYear) {
                return $total + $agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                    return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight / 1000;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->weight / 1000;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

    public static function statPurchaseAmountByMonth($month, $year, $agribuisness_id = null, $delegation_id = null)
    {
        $selectYear = (new GetSelectedYear())->run();

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {

            return $selectYear->purchases()->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) use ($month, $year, $selectYear) {
                return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                    return $t + $item->amount;
                }, 0));
            }, 0);

        } elseif (auth()->user()->type == 'DELEGATION') {

            return auth()->user()->delegation->agribusiness->reduce(function ($total, $agribusiness) use ($month, $year, $selectYear) {
                return $total + $agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                    return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->amount;
                        }, 0));
                    }, 0);
                }, 0);
            }, 0);

        } else {

            return auth()->user()->agribusiness->users->reduce(function ($total, $users) use ($month, $year, $selectYear) {
                return $total + $users->purchases()->where('year_id', $selectYear->id)->whereYear('created_at', $year)->whereMonth('created_at', $month)->get()->reduce(function ($total, $purchase) {
                    return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                        return $t + $item->amount;
                    }, 0));
                }, 0);
            }, 0);
        }
    }

    public static function statPurchaseWeightByDelegation()
    {
        $year = (new GetSelectedYear())->run();

        $data = DB::table('purchase_items')
            ->join('purchases', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->join('users', 'users.id', '=', 'purchases.user_id')
            ->join('agribusinesses', 'agribusinesses.id', '=', 'users.agribusiness_id')
            ->join('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->where('year_id', '=', $year->id)
            ->select('delegations.delegation_name as delegation_name', DB::raw('SUM(purchase_items.weight) as total_weight'))
            ->groupBy('delegations.delegation_name')
            ->get();

        return $data;
    }


    public function depotventes()
    {
        return $this->hasMany(Depotvente::class);
    }

    /**
     * Fetch the related monitoring activity on-demand.
     * Use this method explicitly when needed to avoid performance issues.
     *
     * Looks for GENERIC_API_REQUEST activities with path api/v1/purchase/sms/store or api/v1/purchase/store
     */
    public function findMonitoringActivity()
    {
        if (!$this->reference_synchro) {
            return null;
        }

        return MonitoringActivity::where('activity_type', 'GENERIC_API_REQUEST')
            ->where(function ($query) {
                $query->where('activity_input->path', 'like', '%api/v1/purchase/sms/store%')
                      ->orWhere('activity_input->path', 'like', '%api/v1/purchase/store%');
            })
            ->where('activity_input->parameters->id', $this->reference_synchro)
            ->first();
    }

    public static function statPurchaseAmountByYear($year, $compagne_id, $agribusiness_id = null, $delegation_id = null)
    {
        if (is_null($compagne_id)) {
            $selectYear = (new GetSelectedYear())->run();
        } else {
            $selectYear = Year::find($compagne_id);
        }

        $query = DB::table('purchases')
            ->select(DB::raw('MONTH(purchases.created_at) as month, SUM(purchase_items.amount) as total'))
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereYear('purchases.created_at', $year)
            ->where('purchases.year_id', $selectYear->id)
            ->groupBy(DB::raw('MONTH(purchases.created_at)'));

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            // No additional where clauses needed for admin, developer, or panelys agent
        } elseif (auth()->user()->type == 'DELEGATION') {
            $query->whereIn('purchases.user_id', function ($query) use ($delegation_id) {
                $query->select('users.id')
                    ->from('users')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->where('agribusinesses.delegation_id', $delegation_id);
            });

        } else {
            $query->whereIn('purchases.user_id', function ($query) use ($agribusiness_id) {
                $query->select('users.id')
                    ->from('users')
                    ->where('users.agribusiness_id', $agribusiness_id);
            });
        }

        return $query->pluck('total', 'month')->toArray();
    }

    public static function statPurchaseWeightByYear($year, $compagne_id, $agribusiness_id = null, $delegation_id = null)
    {
        if (is_null($compagne_id)) {
            $selectYear = (new GetSelectedYear())->run();
        } else {
            $selectYear = Year::find($compagne_id);
        }

        $query = DB::table('purchases')
            ->select(DB::raw('MONTH(purchases.created_at) as month, SUM(purchase_items.weight) / 1000 as total'))
            ->join('purchase_items', 'purchases.id', '=', 'purchase_items.purchase_id')
            ->whereYear('purchases.created_at', $year)
            ->where('purchases.year_id', $selectYear->id)
            ->groupBy(DB::raw('MONTH(purchases.created_at)'));

        if (auth()->user()->isAdmin() || auth()->user()->isDeveloper() || auth()->user()->isPanelysAgent()) {
            // No additional where clauses needed for admin, developer, or panelys agent
        } elseif (auth()->user()->type == 'DELEGATION') {
            $query->whereIn('purchases.user_id', function ($query) use ($delegation_id) {
                $query->select('users.id')
                    ->from('users')
                    ->join('agribusinesses', 'users.agribusiness_id', '=', 'agribusinesses.id')
                    ->where('agribusinesses.delegation_id', $delegation_id);
            });
        } else {
            $query->whereIn('purchases.user_id', function ($query) use ($agribusiness_id) {
                $query->select('users.id')
                    ->from('users')
                    ->where('users.agribusiness_id', $agribusiness_id);
            });
        }

        return $query->pluck('total', 'month')->toArray();
    }

}
