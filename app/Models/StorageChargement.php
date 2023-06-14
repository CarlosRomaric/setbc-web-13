<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorageChargement extends Model
{
    protected $table = 'storage_chargement';

    protected $primaryKey = ['storage_id', 'chargement_id'];
    public $incrementing = false;
    
    protected $keyType = 'string';
}
