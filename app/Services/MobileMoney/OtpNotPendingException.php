<?php

namespace App\Services\MobileMoney;

use RuntimeException;

/**
 * Le second code n'a de sens que rattaché à une demande EN COURS du producteur :
 * ici, il n'y en a pas (jamais demandée, expirée, essais épuisés ou déjà confirmée).
 */
class OtpNotPendingException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("Aucune demande en cours pour ce numéro. Envoyez d'abord le code au producteur.");
    }
}
