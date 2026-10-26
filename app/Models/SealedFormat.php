<?php

namespace App\Models;

class SealedFormat extends Model
{
    protected $casts = [
        'length' => 'integer',
        'prefix_length' => 'integer',
        'ranges' => 'array',
        'is_active' => 'boolean',
    ];

    public function definition(): array
    {
        return $this->only(['length', 'prefix_length', 'regex', 'ranges']);
    }

    public function authorizations()
    {
        return $this->hasMany(SealedFormatAuthorization::class, 'format', 'code');
    }
}
