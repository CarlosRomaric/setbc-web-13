<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;

class Depotvente extends Model
{
    use HasFactory;

    protected $fillable = [
        'agribusiness_id',
        'farmer_id',
        'purchase_id',
        'due_date'
    ];


    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function farmer()
    {
        return $this->belongsTo(Farmer::class);
    }

    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }


}
