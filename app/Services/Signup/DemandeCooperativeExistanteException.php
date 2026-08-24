<?php

namespace App\Services\Signup;

use RuntimeException;

/**
 * Une demande existe déjà pour ce matricule — soit une demande en attente, soit
 * une coopérative déjà créée.
 *
 * Ce n'est PAS une erreur technique, c'est une issue normale et fréquente :
 *
 *   - côté formulaire, deux personnes de la même coopérative peuvent s'inscrire
 *     à quelques minutes d'intervalle ;
 *   - côté reprise automatique, c'est le garde-fou qui empêche de recréer une
 *     demande pour une coopérative déjà connue de SETBC.
 *
 * Les deux appelants la rattrapent et la traduisent dans leur langage : un 409
 * JSON pour le contrôleur, une ligne « ignorée » dans le rapport pour la commande.
 */
class DemandeCooperativeExistanteException extends RuntimeException
{
    /** @var string */
    private $matricule;

    public function __construct(string $matricule)
    {
        parent::__construct("Une demande existe déjà pour le matricule {$matricule}.");

        $this->matricule = $matricule;
    }

    public function matricule(): string
    {
        return $this->matricule;
    }
}
