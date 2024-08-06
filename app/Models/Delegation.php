<?php

namespace App\Models;


class Delegation extends Model
{

    public function agribusiness()
    {
        return $this->hasMany(Agribusiness::class);
    }

    public function farmers()
    {
        return $this->hasMany(Farmer::class,'delegation','delegation_name');
    }

    public function cities()
    {
        return $this->hasMany(Citie::class);
    }

    public function departements()
    {
        return $this->hasMany(Departement::class,'delegation_id','identifier');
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
