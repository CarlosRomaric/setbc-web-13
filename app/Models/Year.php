<?php

namespace App\Models;

use App\Support\CampagneVisible;
use Illuminate\Database\Eloquent\Builder;

class Year extends Model
{

    public function quotaFarmers()
    {
        return $this->hasMany(QuotaFarmer::class);
    }

    public function purchases()
    {
        return $this->hasMany(Purchase::class);
    }

    public function speculation()
    {
        return $this->belongsTo(Speculation::class);
    }

    /**
     * ========================================================================
     *  « LA CAMPAGNE EN COURS » — MAIS EN COURS POUR QUI ?
     * ========================================================================
     *
     * Cette portée remplace le « where('state', 1) » qui était recopié dans
     * une soixantaine d'endroits. Pour tout le monde, elle en est l'exacte
     * traduction : même clause, même ordre, mêmes lignes.
     *
     * La seule exception est l'utilisateur d'une coopérative fermée faute
     * d'agrément du Conseil. Le site lui est de nouveau ouvert, mais la
     * campagne en cours ne le concerne pas : on lui substitue la précédente.
     * Voir App\Support\CampagneVisible pour le pourquoi et la définition de
     * « précédente ».
     *
     * ------------------------------------------------------------------------
     *  POURQUOI UNE PORTÉE, ET NON UNE PORTÉE GLOBALE
     * ------------------------------------------------------------------------
     *
     * Une portée GLOBALE (booted() + addGlobalScope) s'appliquerait sans qu'on
     * l'écrive, donc aussi aux endroits qui doivent voir la vraie campagne en
     * cours : l'administration des campagnes, qui écrit précisément cette
     * colonne `state`, et l'API mobile. Et surtout, elle ne pourrait
     * qu'AJOUTER une condition à « state = 1 » — jamais la remplacer, qui est
     * tout l'objet de la manœuvre.
     *
     * Une portée nommée, elle, se voit sur la ligne d'appel. Un lecteur qui
     * tombe sur « Year::enCours() » sait qu'il y a une règle ; un lecteur qui
     * tombe sur « Year::where('state', 1) » sait qu'il n'y en a pas. Les deux
     * écritures coexistent, et c'est voulu.
     *
     * ------------------------------------------------------------------------
     *  ⚠️ CE QUI RESTE EN « where('state', 1) », ET POURQUOI
     * ------------------------------------------------------------------------
     *
     *   Admin\YearController  administre la colonne `state` elle-même. Lui
     *                         cacher la campagne en cours serait absurde.
     *   API\*                 le terrain. Un achat enregistré au bord du champ
     *                         doit se rattacher à la campagne réellement en
     *                         cours, jamais à une campagne close.
     *
     * (Sur l'API, la substitution ne se déclencherait de toute façon pas :
     * CooperativeNonAgreee n'interroge que le garde « web ». La ceinture et les
     * bretelles sont ici volontaires — le jour où quelqu'un partagera un
     * service entre le site et l'API, l'intention restera lisible.)
     */
    public function scopeEnCours(Builder $query): Builder
    {
        return CampagneVisible::contraindre($query, $this->getTable());
    }
}
