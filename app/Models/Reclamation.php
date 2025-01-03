<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Reclamation extends Model
{
    use HasFactory;

    protected $fillable = [
        'reference',
        'transaction_date',
        'delegue',
        'producteur',
        'montant',
        'poids',
        'nom_prenoms',
        'email',
        'contact',
        'type_reclamation',
        'piece_jointe',
        'description',
        'purchase_id',
        'user_id',
        'year_id',
    ];

    //cast datetime
    protected $casts = [
        'transaction_date' => 'datetime',
    ];


    public function purchase()
    {
        return $this->belongsTo(Purchase::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function year()
    {
        return $this->belongsTo(Year::class);
    }
}
