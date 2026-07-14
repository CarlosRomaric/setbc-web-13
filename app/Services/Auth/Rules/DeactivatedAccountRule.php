<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;

/**
 * ============================================================================
 *  RÈGLE : LE COMPTE DE L'UTILISATEUR EST-IL ENCORE ACTIF ?
 * ============================================================================
 *
 * Ici on ne regarde plus la coopérative (c'est le rôle de la règle précédente),
 * mais l'utilisateur LUI-MÊME : la colonne `is_active` de la table `users`.
 *
 * Cas typique : un employé quitte la coopérative. Celle-ci reste bien active,
 * mais on coupe l'accès de cette personne en particulier.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE CLASSE SÉPARÉE POUR UN SEUL « if » ?
 * ----------------------------------------------------------------------------
 *
 * La question est légitime : ça paraît beaucoup de cérémonie pour trois lignes.
 * Deux raisons, très concrètes :
 *
 *   1. Chaque classe a UNE seule raison de changer. Si demain la définition d'un
 *      « compte désactivé » évolue (ajout d'une date d'expiration, par exemple),
 *      on modifie CE fichier, et on sait que rien d'autre ne peut casser. C'est
 *      le « S » de SOLID (Single Responsibility).
 *
 *   2. On peut la tester seule, en trois lignes, sans jamais lancer de vraie
 *      connexion HTTP ni monter tout le contrôleur.
 */
class DeactivatedAccountRule implements LoginRule
{
    /**
     * Le double espace après la virgule est celui du message d'origine. Il est
     * conservé volontairement : le but de la refonte est de réorganiser le code
     * SANS changer une virgule de ce que voit l'utilisateur. Retoucher le texte
     * mélangerait deux sujets, et rendrait toute régression plus dure à situer.
     */
    public const MESSAGE = 'Votre compte a été désactivé,  merci de vous renseigner auprès de votre coopérative';

    public function denialFor(User $user): ?LoginDenial
    {
        // Comparaison avec « == » (deux signes) et non « === » (trois) : c'est
        // volontaire. Selon la configuration de la base, is_active peut remonter
        // sous forme d'entier 0 ou de chaîne "0". Le « == » traite les deux de la
        // même façon, alors que « === » exigerait le type exact et laisserait
        // passer la chaîne "0" — donc un compte désactivé pourrait se connecter.
        if ($user->is_active == 0) {
            return LoginDenial::halting(self::MESSAGE);
        }

        return null;
    }
}
