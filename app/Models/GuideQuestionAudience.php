<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ============================================================================
 *  LE CIBLAGE D'UNE QUESTION VERS UN PUBLIC
 * ============================================================================
 *
 * Une ligne = « cette question s'adresse à ce public ». Simple table de liaison
 * entre une question et une clé de public (COOPERATIVE, ADG…).
 *
 * ⚠️ On étend l'Eloquent STANDARD, pas App\Models\Model. Deux raisons :
 *   • la clé est un bigint auto-incrémenté, pas un UUID — la génération d'UUID
 *     de App\Models\Model écraserait l'auto-incrément ;
 *   • cette table n'a pas les colonnes date/birthday piégées du modèle maison.
 */
class GuideQuestionAudience extends Eloquent
{
    protected $guarded = [];

    public $timestamps = false;

    /** La question à laquelle ce ciblage appartient. */
    public function question(): BelongsTo
    {
        return $this->belongsTo(GuideQuestion::class, 'guide_question_id');
    }
}
