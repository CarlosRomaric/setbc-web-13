<?php

namespace App\Tables\Concerns;

use App\Models\Rechargement;
use Illuminate\Database\Eloquent\Builder;

/**
 * Ce que partagent les tables de rechargements (banque et points de vente) :
 * le statut choisi dans la liste déroulante, et la recherche.
 */
trait FiltresRechargement
{
    /** « tout », « en attente », ou tout autre libellé pour « traité ». */
    public $selectedStatus = 'tout';

    public function getStatus($value)
    {
        $this->selectedStatus = is_string($value) ? $value : 'tout';
    }

    /**
     * À l'ouverture, les rechargements « nouveaux » ne le sont plus. Reprise à
     * l'identique de l'ancien mount() (la règle porte sur toute la table).
     */
    protected function marquerRechargementsVus(): void
    {
        Rechargement::where('visible', '=', 1)->update(['visible' => 0]);
    }

    protected function appliquerStatut(Builder $query): void
    {
        if ($this->selectedStatus === 'tout') {
            return;
        }

        $this->selectedStatus === 'en attente'
            ? $query->where('status', 'PENDING')
            : $query->where('status', '<>', 'PENDING');
    }

    /** Recherche groupée : ne sort jamais de la coopérative ni de la campagne. */
    protected function rechercheRechargement(Builder $query, string $like, array $colonnes): void
    {
        $term = $this->searchTerm();
        $jour = strtotime($term) ? date('Y-m-d', strtotime($term)) : null;

        $query->where(function (Builder $group) use ($like, $colonnes, $term, $jour) {
            foreach ($colonnes as $colonne) {
                $group->orWhere($colonne, 'like', $like);
            }

            $group->orWhere('amount', 'like', $this->likeExact($term));

            if ($jour !== null) {
                $group->orWhereDate('created_at', '=', $jour);
            }
        });
    }
}
