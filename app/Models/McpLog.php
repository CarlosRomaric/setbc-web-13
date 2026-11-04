<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;
use LogicException;

/**
 * Une ligne du journal MCP — une demande et sa réponse.
 *
 * ⚠️ AJOUT SEUL. Une ligne écrite ne se modifie ni ne s'efface, par le code
 * comme par un administrateur : c'est ce qui fait de ce journal une preuve.
 * Le modèle refuse donc update/delete ; le script SQL de déploiement retire en
 * plus ces droits au compte applicatif, pour qu'une requête écrite à la main
 * (DB::table) ne contourne pas ce refus.
 *
 * Voir la migration create_mcp_logs_table.
 */
class McpLog extends Eloquent
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'is_error' => 'boolean',
        'created_at' => 'datetime',
    ];

    public function getConnectionName()
    {
        return config('mcp.log_connection') ?: parent::getConnectionName();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    protected static function booted()
    {
        static::updating(function () {
            throw new LogicException('Le journal MCP est en ajout seul : une ligne ne se modifie pas.');
        });

        static::deleting(function () {
            throw new LogicException('Le journal MCP est en ajout seul : une ligne ne s\'efface pas.');
        });
    }
}
