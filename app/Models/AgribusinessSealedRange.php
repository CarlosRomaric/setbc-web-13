<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgribusinessSealedRange extends Model
{
    use HasFactory;

    protected $fillable = [
        'agribusiness_delegation_mapping_id',
        'start_range',
        'end_range',
    ];

    /**
     * Get the agribusiness delegation mapping that owns this sealed range.
     */
    public function agribusinessDelegationMapping()
    {
        return $this->belongsTo(AgribusinessDelegationMapping::class);
    }
}
