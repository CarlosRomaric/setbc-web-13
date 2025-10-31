<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DailyStatisticsCache extends Model
{
    use HasFactory;

    protected $table = 'daily_statistics_cache';

    protected $fillable = [
        'date',
        'delegation_id',
        'purchases_count',
        'total_amount',
        'push_amount',
        'cash_amount',
        'unique_farmers',
        'total_rechargement',
        'pos_rechargement',
        'bank_rechargement',
        'depot_vente_push_amount',
    ];

    protected $casts = [
        'date' => 'date',
        'purchases_count' => 'integer',
        'unique_farmers' => 'integer',
        'total_amount' => 'decimal:2',
        'push_amount' => 'decimal:2',
        'cash_amount' => 'decimal:2',
        'total_rechargement' => 'decimal:2',
        'pos_rechargement' => 'decimal:2',
        'bank_rechargement' => 'decimal:2',
        'depot_vente_push_amount' => 'decimal:2',
    ];
}
