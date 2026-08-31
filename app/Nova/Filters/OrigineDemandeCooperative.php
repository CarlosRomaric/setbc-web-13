<?php

namespace App\Nova\Filters;

use App\Services\Signup\DemandeCooperative;
use Illuminate\Http\Request;
use Laravel\Nova\Filters\Filter;

/**
 * Trier les demandes selon leur provenance.
 *
 * Les deux sortes de demandes ne se relisent pas de la même façon. Une demande
 * « formulaire » a été saisie par quelqu'un qui connaît sa coopérative. Une
 * demande « Conseil » a été recopiée d'un référentiel, et certaines de ses
 * valeurs sont DÉDUITES : le découpage nom/prénoms du PCA (le Conseil ne stocke
 * qu'un champ « REPRESENTANT »), et surtout l'adresse email du PCA, que le
 * Conseil ne détient pas du tout et que SETBC fabrique — elle ne reçoit rien.
 *
 * Ce filtre existe pour qu'un agent puisse s'attaquer à ce lot-là en connaissance
 * de cause.
 */
class OrigineDemandeCooperative extends Filter
{
    public $name = 'Origine de la demande';

    public function apply(Request $request, $query, $value)
    {
        return $query->where('origine', $value);
    }

    public function options(Request $request)
    {
        return [
            'Saisie au formulaire' => DemandeCooperative::ORIGINE_FORMULAIRE,
            'Reprise du Conseil (CCC)' => DemandeCooperative::ORIGINE_CCC,
        ];
    }
}
