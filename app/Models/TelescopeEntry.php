<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class TelescopeEntry extends Model
{
    use HasFactory;

    protected $table = 'telescope_entries';
    
    protected $casts = [
        'content' => 'json',
    ];

}
