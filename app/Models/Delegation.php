<?php

namespace App\Models;


class Delegation extends Model
{

    public function agribusiness()
    {
        return $this->hasMany(Agribusiness::class);
    }

    public function cities()
    {
        return $this->hasMany(Citie::class);
    }

    public function departements()
    {
        return $this->hasMany(Agribusiness::class);
    }

    public function lots()
    {
        return $this->hasMany(Lot::class);
    }

    public function simboxes()
    {
        return $this->hasMany(Simbox::class);
    }

    public function users()
    {
        return $this->hasMany(User::class);
    }
}
