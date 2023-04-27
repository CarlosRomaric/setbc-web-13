<?php

namespace App\Models;

use Illuminate\Support\Facades\Mail;

class Lot extends Model
{

    protected $dates = [
        'created_at',
        'updated_at'
    ];

	public $lot;


    public function agribusiness()
    {
        return $this->belongsTo(Agribusiness::class);
    }

    public function sealeds()
    {
        return $this->hasMany(Sealed::class);
    }

    public function sealedBadges()
    {
        return $this->hasMany(SealedBadge::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    public function departement()
    {
        return $this->belongsTo(Departement::class);
    }

    public function departements()
    {
        return $this->hasMany(Departement::class);
    }

    public static function send_sealeds(Lot $lot)
    {
        $sealeds = $lot->sealeds()->get();
    	$departement = Departement::find($lot->departement_id);
    	$data = [
        			"objet" => 'SETBC-Commande scellés Lot N°'.$lot->num,
        			"sealeds" => $sealeds,
        			"lot" => $lot,
        			"departement" => $departement
        		];

        //Mail::send('backend.lot.mail', $data, function($message) use ($data) {
            $message->to(['ekjd06@yahoo.fr','isholalamine41@gmail.com','a.kongo@panelyscash.com','i.fleifel@panelys.com'], '')->subject($data["objet"]);
            $message->to([
    		    'ekjd06@yahoo.fr',
                'isholalamine41@gmail.com',
                'a.kongo@panelyscash.com',
                'i.fleifel@panelys.com'
            ], '')->subject($data["objet"]);

        	$file = "storage/documents/scellé-".time().".pdf";
         	$pdf = \PDF::loadView('backend.lot.print',[
         	    "sealeds" => $data["sealeds"],
                "lot" => $data["lot"],
                "departement" => $data["departement"]
            ])->setPaper('a4', 'portrait');
         	$pdf->save(public_path($file));
        	$message->attach(public_path($file));
		});

    }

}
