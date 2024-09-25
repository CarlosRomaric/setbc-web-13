<?php

namespace App\Models;


class Rechargement extends Model
{

	public function user()
    {
    	return $this->belongsTo(User::class);
    }


    public static function getNewAskBank($agribusiness_id)
    {
        $nbreNewRequestBank = Rechargement::orderBy('created_at','DESC')
                                          ->where('type','<>','POS')
                                          ->where('status','=','TOP UP DONE')
                                          ->where('visible','=',1)
                                          ->with('user')
                                          ->whereHas('user', function($query) use($agribusiness_id){
                                            $query->where('agribusiness_id','=',$agribusiness_id);
                                          })
                                          ->get();
        return $nbreNewRequestBank->count();
    }

    public static function getNewAskPos($agribusiness_id)
    {
        $nbreNewRequestPos = Rechargement::orderBy('created_at','DESC')
                                          ->where('type','=','POS')
                                          ->where('visible','=',1)
                                          ->with('user')
                                          ->whereHas('user', function($query) use($agribusiness_id){
                                            $query->where('agribusiness_id','=',$agribusiness_id);
                                          })
                                          ->get();
        return $nbreNewRequestPos->count();
    }
}
