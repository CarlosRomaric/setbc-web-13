<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model as Eloquent;

/**
 * Une correction proposée par Claude, en attente de confirmation par
 * l'utilisateur qui l'a demandée. Voir la migration create_mcp_proposals_table.
 */
class McpProposal extends Eloquent
{
    public const PENDING = 'pending';
    public const CONFIRMED = 'confirmed';
    public const CANCELLED = 'cancelled';
    public const MISMATCH = 'mismatch';
    public const FAILED = 'failed';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $casts = [
        'side_effects' => 'array',
        'operations' => 'array',
        'rehearsal' => 'array',
        'result' => 'array',
        'expires_at' => 'datetime',
        'decided_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING && $this->expires_at->isFuture();
    }
}
