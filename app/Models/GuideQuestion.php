<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ============================================================================
 *  UNE QUESTION DU GUIDE INTERACTIF
 * ============================================================================
 *
 * Une question + sa réponse, et la liste des publics à qui elle s'adresse
 * (relation « audiences »). On étend App\Models\Model (et non l'Eloquent
 * standard) pour hériter de la génération automatique d'UUID à la création et
 * du formatage des dates propre à ce projet.
 *
 * ⚠️ Rappel du piège maison : sur App\Models\Model, « $model->created_at » est
 * une CHAÎNE (un accesseur la reformate), pas un objet Carbon. Ne jamais faire
 * « $q->created_at->copy() ». Nos colonnes à nous (is_active, position) n'ont
 * pas ce piège.
 */
class GuideQuestion extends Model
{
    protected $casts = [
        'is_active' => 'boolean',
        'position' => 'integer',
    ];

    /** Les publics ciblés par cette question (COOPERATIVE, ADG…). */
    public function audiences(): HasMany
    {
        return $this->hasMany(GuideQuestionAudience::class);
    }

    /** Les clés de public sous forme de simple tableau : ['COOPERATIVE', 'ADG']. */
    public function audienceKeys(): array
    {
        return $this->audiences->pluck('audience')->all();
    }

    // ------------------------------------------------------------------------
    // FILTRES DE LECTURE (scopes)
    // ------------------------------------------------------------------------

    /** Seulement les questions publiées. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', '=', true);
    }

    /**
     * Les questions visibles pour au moins un des publics donnés.
     *
     * whereHas + whereIn : une jointure indexée sur la table de liaison. Si la
     * liste des publics est vide (utilisateur sans public), on ne renvoie RIEN —
     * surtout pas tout : « whereIn([]) » produit une condition toujours fausse,
     * ce qui est exactement le comportement voulu.
     */
    public function scopeForAudiences(Builder $query, array $audienceKeys): Builder
    {
        return $query->whereHas('audiences', function (Builder $sub) use ($audienceKeys) {
            $sub->whereIn('audience', $audienceKeys);
        });
    }

    /** L'ordre d'affichage : position croissante, puis les plus récentes d'abord. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position', 'asc')->orderBy('created_at', 'desc');
    }
}
