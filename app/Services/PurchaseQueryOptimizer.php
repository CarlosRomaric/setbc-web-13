<?php

namespace App\Services;

use App\Models\Purchase;
use Illuminate\Database\Eloquent\Builder;

class PurchaseQueryOptimizer
{
    /**
     * Optimiser la requête de base pour les achats avec des index appropriés
     */
    public static function optimizeBaseQuery(): Builder
    {
        return Purchase::query()
            ->select([
                'purchases.id',
                'purchases.reference',
                'purchases.type',
                'purchases.origin',
                'purchases.status',
                'purchases.certifications',
                'purchases.amount_push',
                'purchases.created_at',
                'purchases.date_paiement',
                'purchases.year_id',
                'purchases.user_id',
                'purchases.farmer_id',
                'purchases.reference_synchro'
            ])
            ->with([
                'user:id,firstname,lastname,phone,agribusiness_id,type',
                'farmer:id,firstname,lastname,phone,residence,delegation',
                'year:id,name',
                'purchaseItems:id,purchase_id,weight,amount,code',
                'depotventes:id,purchase_id,due_date'
            ]);
    }

    /**
     * Appliquer des filtres de recherche optimisés
     */
    public static function applyOptimizedSearchFilters(Builder $query, $search)
    {
        if (empty($search)) {
            return $query;
        }

        // Pour les recherches de numéros de téléphone, on privilégie la recherche par préfixe
        $phoneSearch = preg_replace('/[^0-9]/', '', $search);

        $query->where(function($query) use ($search, $phoneSearch) {
            $query->where('purchases.reference', 'like', '%' . $search . '%')
                ->orWhere('purchases.type', 'like', '%' . $search . '%')
                ->orWhere('purchases.origin', 'like', '%' . $search . '%')
                ->orWhere('purchases.status', 'like', '%' . $search . '%')
                ->orWhere('purchases.certifications', 'like', '%' . $search . '%')
                ->orWhereHas('purchaseItems', function ($query) use ($search) {
                    $query->where('purchase_items.code', 'like', '%' . $search . '%');
                })
                ->orWhereHas('farmer', function ($query) use ($search, $phoneSearch) {
                    $query->where(function($query) use ($search, $phoneSearch) {
                        $query->where('farmers.lastname', 'like', '%' . $search . '%')
                            ->orWhere('farmers.firstname', 'like', '%' . $search . '%')
                            ->orWhereRaw("farmers.phone LIKE ?", [$phoneSearch . '%'])
                            ->orWhere('farmers.residence', 'like', '%' . $search . '%')
                            ->orWhere('farmers.delegation', 'like', '%' . $search . '%');
                    });
                })
                ->orWhereHas('user', function ($query) use ($search, $phoneSearch) {
                    $query->where(function($query) use ($search, $phoneSearch) {
                        $query->where('users.lastname', 'like', '%' . $search . '%')
                            ->orWhere('users.firstname', 'like', '%' . $search . '%')
                            ->orWhereRaw("users.phone LIKE ?", [$phoneSearch . '%'])
                            ->orWhere('users.email', 'like', '%' . $search . '%')
                            ->orWhere('users.username', 'like', '%' . $search . '%');
                    });
                })
                ->orWhereHas('year', function ($query) use ($search) {
                    $query->where('years.name', 'like', '%' . $search . '%')
                        ->orWhere('years.price', 'like', '%' . $search . '%');
                });
        });

        return $query;
    }

    /**
     * Appliquer les filtres de plage de dates
     */
    public static function applyDateFilters(Builder $query, $startDate = null, $endDate = null)
    {
        if ($startDate) {
            $query->whereDate('purchases.created_at', '>=', $startDate);
        }

        if ($endDate) {
            $query->whereDate('purchases.created_at', '<=', $endDate);
        }

        return $query;
    }

    /**
     * Appliquer les filtres de type d'achat
     */
    public static function applyTypePurchaseFilters(Builder $query, $selectedTypePurchase)
    {
        if ($selectedTypePurchase === 'TOUT' || !$selectedTypePurchase) {
            return $query;
        }

        if ($selectedTypePurchase === 'VENTE DIRECTE') {
            $query->whereDoesntHave('depotventes');
        }

        if ($selectedTypePurchase === 'DEPOT VENTE') {
            $query->whereHas('depotventes');
        }

        if ($selectedTypePurchase === 'PAIEMENT EN ATTENTE') {
            $query->where(function ($subQuery) {
                $subQuery->where('status', 'IMPAYE')
                         ->orWhereNull('status');
            });
        }

        if ($selectedTypePurchase === 'PAIEMENT EFFECTUÉ') {
            $query->where('status', 'PAYE');
        }

        if ($selectedTypePurchase === 'PAIEMENT NON EFFECTUÉ') {
            $query->where(function ($subQuery) {
                $subQuery->whereNull('status')
                         ->orWhere('status', '!=', 'PAYE');
            });
        }

        return $query;
    }
}