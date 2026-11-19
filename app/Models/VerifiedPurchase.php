<?php

namespace App\Models;

class VerifiedPurchase extends Model
{
    /** Tirages au plus avant d'abandonner (une collision coûte une lecture d'index). */
    public const ESSAIS_REFERENCE = 20;

    /**
     * Nouveau numéro de reçu de vérification, libre : « REP-dddd-dddd ».
     *
     * Le 09/11/2026 l'ancien format « REP-ddd-ddd » (810 000 numéros) était
     * plein à 94,7 % : chaque tirage tombait 19 fois sur 20 sur un numéro pris,
     * chaque contrôle balayait la table faute d'index, et le job dépassait son
     * délai (erreurs 08S01 / 0x2714 en continu). Même panne que les références
     * d'achat « P-ddd-ddd » le 02/11/2026.
     *
     * 81 M numéros : au rythme de la campagne, des années de marge. Les anciens
     * reçus gardent leur numéro ; les deux formats ne peuvent pas se confondre
     * (le second bloc a 3 chiffres d'un côté, 4 de l'autre).
     */
    public static function nouvelleReference(): string
    {
        for ($essai = 0; $essai < self::ESSAIS_REFERENCE; $essai++) {
            $reference = sprintf('REP-%d-%d', random_int(1000, 9999), random_int(1000, 9999));

            if (!static::query()->where('reference', $reference)->exists()) {
                return $reference;
            }
        }

        throw new \RuntimeException('Aucun numéro de reçu de vérification libre après ' . self::ESSAIS_REFERENCE . ' tirages.');
    }

    public static function boot()
    {
        parent::boot();

        static::deleting(function ($verifiedPurchase) {
            $verifiedPurchase->items()->delete();
        });
    }

    public function storage()
    {
        return $this->belongsTo(Storage::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function items()
    {
        return $this->hasMany(VerifiedPurchaseItem::class);
    }
}
