<?php

namespace App\Services\MobileMoney;

use RuntimeException;

/**
 * Un code a déjà été envoyé il y a quelques secondes : on refuse d'en renvoyer un.
 *
 * Ce garde-fou protège trois choses à la fois :
 *
 *   - le producteur, qu'on ne veut pas inonder de SMS (ni harceler via ce
 *     formulaire, ce qui serait autrement trivial) ;
 *   - le crédit SMS de la plateforme, car chaque message est facturé ;
 *   - le délégué lui-même, qui appuie souvent deux fois quand le réseau rame.
 *
 * « retryAfter » dit au mobile combien de secondes attendre : il peut ainsi
 * griser le bouton et afficher un décompte, plutôt que de laisser l'utilisateur
 * marteler un bouton qui refuse.
 */
class OtpThrottledException extends RuntimeException
{
    public function __construct(public int $retryAfter, ?string $message = null)
    {
        parent::__construct(
            $message ?? "Un code a déjà été envoyé. Réessayez dans {$retryAfter} secondes."
        );
    }
}
