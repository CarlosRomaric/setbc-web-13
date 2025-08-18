<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reclamation extends Model
{

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'reference',
        'initiator',
        'email',
        'phone',
        'reclamation_type',
        'description',
        'attachment',
        'message_content',
        'statut',
        'canal',
        'agribusiness_id',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    /**
     * Get the agribusiness that owns the reclamation.
     */
    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }
}
