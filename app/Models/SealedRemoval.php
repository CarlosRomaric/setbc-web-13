<?php

namespace App\Models;

/**
 * Une opération de l'outil « Retrait de scellés » du portail développeur.
 *
 * Voir la migration create_sealed_removals_table pour le rôle du snapshot.
 */
class SealedRemoval extends Model
{
    public const MODE_CHARGEMENT = 'chargement';
    public const MODE_ACHAT = 'achat';

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getWeightAttribute($weight)
    {
        return (float) $weight;
    }

    public function getModeLabelAttribute(): string
    {
        return $this->mode === self::MODE_ACHAT
            ? "Suppression de l'achat"
            : 'Retrait du chargement';
    }

    /** Le snapshot décodé : les lignes telles qu'elles étaient avant l'opération. */
    public function snapshotData(): array
    {
        return json_decode((string) $this->snapshot, true) ?: [];
    }
}
