<?php

namespace App\Models;

class SealedFormat extends Model
{
    // Compatibilité du schéma existant ; ces colonnes ne définissent plus la règle.
    protected $attributes = ['prefix_length' => 0, 'ranges' => '[]'];

    protected $casts = [
        'length' => 'integer',
        'prefix_length' => 'integer',
        'ranges' => 'array',
        'is_active' => 'boolean',
        'applies_to_all' => 'boolean',
    ];

    public function definition(): array
    {
        return $this->only(['length', 'regex']);
    }

    public function authorizations()
    {
        return $this->hasMany(SealedFormatAuthorization::class, 'format', 'code');
    }
}
