<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;

class Speculation extends Model
{
    use RetrievingByTypeTrait;

    protected $dates = [
        'created_at',
        'updated_at'
    ];

    public function years()
    {
        return $this->hasMany(Year::class);
    }

}
