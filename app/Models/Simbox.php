<?php

namespace App\Models;


class Simbox extends Model
{

  protected $table = 'simbox';

  public function delegation(){

    return $this->belongsTo('delegation');
    
  }


}
