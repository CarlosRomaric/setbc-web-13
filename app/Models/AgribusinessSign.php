<?php

namespace App\Models;

/**
 * Une demande de création de coopérative.
 *
 * L'envoi à Panelys (« initCoopCreation ») ne vit plus ici : voir
 * App\Services\Signup\EnvoiDemandePush.
 */
class AgribusinessSign extends Model
{

    protected $casts = [
        'created_at' => 'datetime',
        'updated_at' => 'datetime', // optional but common
    ];

}
