<?php

namespace App\Models;

use App\Services\Sealed\SealedFormatPolicy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AgribusinessSealedRange extends Model
{
    use HasFactory;

    protected static function booted()
    {
        static::saving(function ($range) {
            $policy = app(SealedFormatPolicy::class);
            if ($policy::isNewFormat((string) $range->start_range) || $policy::isNewFormat((string) $range->end_range)) {
                $mapping = $range->agribusinessDelegationMapping;
                $coop = $mapping ? Agribusiness::where('reference', $mapping->agribusiness_reference)->first() : null;
                $policy->assertRange((string) $range->start_range, (string) $range->end_range, $coop);
            }
        });
    }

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
