<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * Un classeur d'export gardé sur le serveur parce que le mail n'a pas pu le
 * livrer. Voir la migration create_export_files_table pour le pourquoi.
 */
class ExportFile extends Model
{
    /**
     * Combien de jours le fichier reste téléchargeable.
     *
     * Assez pour couvrir un week-end et une panne de mail prolongée ; pas plus,
     * parce que ces classeurs contiennent des noms de producteurs et qu'ils
     * n'ont rien à faire sur le disque du serveur au-delà de leur usage.
     */
    public const DUREE_DE_CONSERVATION_EN_JOURS = 7;

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
        'expires_at' => 'datetime',
        'downloaded_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /** Les fichiers encore téléchargeables. */
    public function scopeDisponibles(Builder $requete): Builder
    {
        return $requete->where('expires_at', '>', now());
    }

    /** Le fichier est-il encore là, et encore dans son délai ? */
    public function estDisponible(): bool
    {
        return $this->expires_at->isFuture()
            && Storage::disk('local')->exists($this->path);
    }
}
