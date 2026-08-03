<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;

/**
 * ============================================================================
 *  UNE RÈGLE DE LA GRILLE DES FRAIS MOBILE MONEY
 * ============================================================================
 *
 * « Chez tel opérateur, pour un montant compris entre X et Y, les frais valent
 * tant. » L'application mobile télécharge ces règles et les affiche au délégué
 * et au producteur avant de valider un achat.
 *
 * ⚠️ Ces frais sont INFORMATIFS : rien n'est retranché, rien n'est facturé. Voir
 * la migration create_mobile_money_fees_table pour le détail et pour ce qu'il
 * faudrait ajouter le jour où ils seraient réellement prélevés.
 *
 * Ce modèle ne fait que DÉCRIRE une règle et savoir l'appliquer à un montant
 * (computeFee). CHOISIR la bonne règle parmi toutes, c'est le travail du service
 * App\Services\MobileMoney\FeeCalculator.
 */
class MobileMoneyFee extends Model
{
    protected $table = 'mobile_money_fees';

    /** Les trois formes de tarif. Source unique des valeurs écrites en base. */
    public const KIND_FIXED = 'FIXED';
    public const KIND_PERCENT = 'PERCENT';
    public const KIND_MIXED = 'MIXED';

    /** La clé sous laquelle la grille complète est mise en cache. */
    public const CACHE_KEY = 'mobile_money_fees.grid';

    protected $casts = [
        'min_amount' => 'integer',
        'max_amount' => 'integer',
        'fixed_amount' => 'integer',
        'percent_rate' => 'float',
        'min_fee' => 'integer',
        'max_fee' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * Les libellés lisibles des trois formes de tarif, pour les écrans.
     *
     * @return array<string, string>
     */
    public static function kinds(): array
    {
        return [
            self::KIND_FIXED => 'Montant fixe',
            self::KIND_PERCENT => 'Pourcentage du montant',
            self::KIND_MIXED => 'Mixte (fixe + pourcentage)',
        ];
    }

    /**
     * ⚠️ VIDER LE CACHE DÈS QU'UNE RÈGLE CHANGE.
     *
     * La grille est mise en cache parce que chaque appareil la télécharge à la
     * synchronisation (voir config/mobile-money.php). Sans ce crochet, un
     * gestionnaire corrigerait un tarif et les délégués continueraient à voir
     * l'ancien pendant une heure — sans comprendre pourquoi, et sans qu'aucune
     * erreur ne se produise. C'est exactement le genre de bug qu'on ne retrouve
     * jamais.
     */
    public static function boot()
    {
        parent::boot();

        static::saved(function () {
            Cache::forget(self::CACHE_KEY);
        });

        static::deleted(function () {
            Cache::forget(self::CACHE_KEY);
        });
    }

    // ------------------------------------------------------------------------
    // LE CALCUL
    // ------------------------------------------------------------------------

    /**
     * Les frais que CETTE règle applique à ce montant, en francs entiers.
     *
     * Le franc CFA n'a pas de centimes : on arrondit au franc le plus proche.
     * Les bornes min_fee / max_fee sont appliquées EN DERNIER, après le calcul —
     * c'est ce que veut dire « 1 %, au maximum 2 000 F ».
     */
    public function computeFee(int $amount): int
    {
        $fee = 0.0;

        if ($this->kind === self::KIND_FIXED || $this->kind === self::KIND_MIXED) {
            $fee += (float) $this->fixed_amount;
        }

        if ($this->kind === self::KIND_PERCENT || $this->kind === self::KIND_MIXED) {
            // percent_rate est un POURCENTAGE (1.5 = 1,5 %), d'où la division par 100.
            $fee += $amount * ((float) $this->percent_rate) / 100;
        }

        $fee = (int) round($fee);

        if ($this->min_fee !== null && $fee < $this->min_fee) {
            $fee = (int) $this->min_fee;
        }

        if ($this->max_fee !== null && $fee > $this->max_fee) {
            $fee = (int) $this->max_fee;
        }

        return $fee;
    }

    /** Ce montant tombe-t-il dans la tranche de cette règle ? (bornes incluses) */
    public function coversAmount(int $amount): bool
    {
        if ($amount < $this->min_amount) {
            return false;
        }

        return $this->max_amount === null || $amount <= $this->max_amount;
    }

    /**
     * La description du tarif en une ligne, pour les écrans et l'API.
     * Ex. : « 100 F + 1,5 % (max 2 000 F) ».
     */
    public function getFormulaLabelAttribute(): string
    {
        $parts = [];

        if ($this->kind === self::KIND_FIXED || $this->kind === self::KIND_MIXED) {
            $parts[] = number_format($this->fixed_amount, 0, ',', ' ') . ' F';
        }

        if ($this->kind === self::KIND_PERCENT || $this->kind === self::KIND_MIXED) {
            // rtrim enlève les zéros inutiles : « 1,500 % » devient « 1,5 % ».
            $rate = rtrim(rtrim(number_format($this->percent_rate, 3, ',', ' '), '0'), ',');
            $parts[] = $rate . ' %';
        }

        $label = implode(' + ', $parts);

        if ($this->min_fee !== null) {
            $label .= ' (min ' . number_format($this->min_fee, 0, ',', ' ') . ' F)';
        }

        if ($this->max_fee !== null) {
            $label .= ' (max ' . number_format($this->max_fee, 0, ',', ' ') . ' F)';
        }

        return $label;
    }

    /** La tranche en une ligne : « 0 – 5 000 F » ou « à partir de 10 001 F ». */
    public function getRangeLabelAttribute(): string
    {
        $min = number_format($this->min_amount, 0, ',', ' ');

        if ($this->max_amount === null) {
            return 'à partir de ' . $min . ' F';
        }

        return $min . ' – ' . number_format($this->max_amount, 0, ',', ' ') . ' F';
    }

    // ------------------------------------------------------------------------
    // FILTRES DE LECTURE (scopes)
    // ------------------------------------------------------------------------

    /** Seulement les règles en vigueur. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', '=', true);
    }

    /**
     * Les règles qui concernent cet opérateur : les siennes ET les règles
     * générales (operator NULL), qui servent de repli. C'est le résolveur qui
     * tranchera ensuite entre les deux — voir FeeCalculator.
     */
    public function scopeForOperator(Builder $query, ?string $operator): Builder
    {
        if ($operator === null) {
            return $query->whereNull('operator');
        }

        return $query->where(function (Builder $sub) use ($operator) {
            $sub->where('operator', '=', $operator)
                ->orWhereNull('operator');
        });
    }

    /** L'ordre d'affichage naturel de la grille : par opérateur, puis par tranche. */
    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('operator', 'asc')->orderBy('min_amount', 'asc');
    }
}
