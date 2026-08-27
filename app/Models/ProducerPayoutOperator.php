<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * ============================================================================
 *  UN OPÉRATEUR MOBILE MONEY, POUR LE PAIEMENT PRODUCTEUR
 * ============================================================================
 *
 * Reflet d'un interrupteur par opérateur de l'écran Push
 * « Paramétrages > Gestion des services > Transfert Producteur ».
 *
 * ⚠️ `is_available` NE SUFFIT PAS à dire qu'un opérateur est utilisable : il faut
 * aussi que ProducerPayoutStatus::isOpen() soit vrai. L'interrupteur maître ferme
 * tout. Utilisez ProducerPayoutStatus::snapshotForApi(), qui replie déjà ce ET.
 *
 * ⚠️ Cette table est une COPIE de la vérité de Push. Ne rien y écrire à la main :
 * le prochain instantané reçu écraserait la modification.
 */
class ProducerPayoutOperator extends Model
{
    protected $table = 'producer_payout_operators';

    /** La clé sous laquelle la liste des opérateurs d'un service est mise en cache. */
    public const CACHE_KEY_PREFIX = 'producer_payout.operators.';

    // ⚠️ Ne PAS ajouter created_at/updated_at ici : ce serait sans effet. Le
    // modèle de base (App\Models\Model) définit getUpdatedAtAttribute(), et en
    // Eloquent un accesseur l'emporte sur un cast — ces deux colonnes sont donc
    // toujours des CHAÎNES, jamais des Carbon. Voir isStale().
    protected $casts = [
        'is_available' => 'boolean',
        'generated_at' => 'datetime',
    ];

    /**
     * ⚠️ VIDER LE CACHE DÈS QU'UN OPÉRATEUR CHANGE.
     *
     * Sans ce crochet, Panelys couperait MTN et les délégués continueraient à le
     * voir disponible pendant toute la durée du cache — puis leurs versements
     * échoueraient un par un, sans que rien n'indique pourquoi.
     */
    public static function boot()
    {
        parent::boot();

        static::saved(function ($model) {
            Cache::forget(self::cacheKey($model->service_code));
        });

        static::deleted(function ($model) {
            Cache::forget(self::cacheKey($model->service_code));
        });
    }

    public static function cacheKey(?string $serviceCode): string
    {
        return self::CACHE_KEY_PREFIX . ($serviceCode ?? 'unknown');
    }

    /**
     * Les opérateurs d'un service, triés par libellé pour que l'application mobile
     * affiche toujours la même liste dans le même ordre.
     */
    public static function currentFor(string $serviceCode)
    {
        $seconds = (int) config('producer-payout.cache_seconds', 900);

        return Cache::remember(self::cacheKey($serviceCode), $seconds, function () use ($serviceCode) {
            return self::query()
                ->forService($serviceCode)
                ->orderBy('operator_label')
                ->get();
        });
    }

    public function scopeForService(Builder $query, string $serviceCode): Builder
    {
        return $query->where('service_code', '=', $serviceCode);
    }
}
