<?php

namespace App\Models;


class Simbox extends Model
{

  protected $table = 'simbox';


  public function getNumberSimboxAttribute($simbox)
  {
    return str_replace(' ','',$simbox);
  }

  public function delegation(){

    return $this->belongsTo('delegation');
    
  }


}
