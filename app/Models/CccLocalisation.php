<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as EloquentModel;

/**
 * Correspondance entre un code département du Conseil et un département SETBC.
 *
 * Voir la migration create_ccc_localisations_table : les deux numérotations ne
 * coïncident pas, et cette table est DÉDUITE des coopératives déjà appariées
 * plutôt que devinée.
 *
 * N'étend pas App\Models\Model : la clé est un entier auto-incrémenté, pas un
 * UUID, et la classe de base en imposerait un.
 */
class CccLocalisation extends EloquentModel
{
    protected $table = 'ccc_localisations';

    protected $guarded = [];

    protected $casts = [
        'occurrences' => 'integer',
        'confiance' => 'integer',
        'verrouillee' => 'boolean',
    ];

    public function departement()
    {
        return $this->belongsTo(Departement::class, 'departement_id');
    }
}
