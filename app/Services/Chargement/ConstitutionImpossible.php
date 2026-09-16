<?php

namespace App\Services\Chargement;

use RuntimeException;

/**
 * Le chargement ne peut pas être validé tel quel (sélection vide, tolérance de
 * poids dépassée, chargement déjà démarré…). Le message s'adresse au
 * gestionnaire de chargement, tel quel. Rien n'a été enregistré.
 */
class ConstitutionImpossible extends RuntimeException
{
}
