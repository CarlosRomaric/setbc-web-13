<?php

namespace App\Services\MobileMoney;

use RuntimeException;

/**
 * Ce numéro Mobile Money est déjà rattaché à un AUTRE producteur.
 *
 * Un compte Mobile Money ne peut appartenir qu'à un seul producteur : sans cette
 * règle, deux producteurs pourraient désigner le même compte, et l'argent du
 * premier finirait chez le second — une fraude simple à monter et très difficile
 * à démêler après coup.
 *
 * La base de données porte la même règle sur SQL Server (index unique filtré sur
 * le numéro ACTIF de farmer_mobile_money_numbers) : elle est le dernier rempart,
 * contre les écritures simultanées notamment. Cette exception, elle, sert à
 * refuser TÔT — avant même d'envoyer un SMS facturé pour un numéro qu'on
 * n'accepterait pas.
 */
class MobileMoneyPhoneTakenException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct(
            "Ce numéro Mobile Money est déjà utilisé par un autre producteur."
        );
    }
}
