<?php

namespace App\Services\Auth\Rules;

use App\Models\User;
use App\Services\Auth\LoginDenial;
use App\Services\Auth\LoginRule;

/**
 * ============================================================================
 *  RÈGLE : LES RÔLES DE TERRAIN N'ENTRENT PAS DANS L'ADMINISTRATION
 * ============================================================================
 *
 * Contexte métier : SETBC, c'est DEUX applications qui partagent la même base
 * d'utilisateurs.
 *
 *   - le site web        => pour les coopératives, les délégations, l'admin ;
 *   - l'application mobile => pour les gens du terrain, qui enregistrent les
 *     achats de cacao directement au bord du champ.
 *
 * Les rôles de terrain (DELEGUE, PISTEUR, PARTNER) ont donc un compte valide,
 * avec un vrai mot de passe... mais ils n'ont rien à faire sur le site web.
 *
 * Leur mot de passe est correct : ils passent l'AUTHENTIFICATION.
 * Mais ils échouent à l'AUTORISATION : c'est le rôle de cette règle.
 *
 * ----------------------------------------------------------------------------
 *  « implements LoginRule », ça veut dire quoi ?
 * ----------------------------------------------------------------------------
 *
 * Ça veut dire : « je m'engage à respecter le contrat LoginRule », c'est-à-dire
 * à fournir une méthode denialFor(). Si j'oubliais de l'écrire, PHP refuserait
 * de charger le fichier. C'est un garde-fou : le contrat est vérifié par le
 * langage lui-même, pas par la bonne volonté du développeur.
 *
 * Grâce à ça, LoginGuard peut manipuler cette classe sans rien savoir d'elle.
 */
class ForbiddenRoleRule implements LoginRule
{
    /**
     * Le message est une CONSTANTE (const) plutôt qu'un texte écrit directement
     * dans le code plus bas. Avantage : les tests peuvent écrire
     * ForbiddenRoleRule::MESSAGE au lieu de recopier la phrase à l'identique.
     * Si un jour on corrige la formulation, on la corrige à UN SEUL endroit.
     *
     * (La faute « vous n'êtes pas autoriser » vient du message d'origine. On la
     * conserve pour ne pas modifier ce que voient les utilisateurs : corriger
     * l'orthographe est un autre sujet, à traiter séparément.)
     */
    public const MESSAGE = 'Echec de connexion, vous n\'êtes pas autoriser à vous connecter à cet espace.';

    public function denialFor(User $user): ?LoginDenial
    {
        // isDelegue(), isPisteur() et isPartner() viennent du trait UserRoleTrait,
        // greffé sur le modèle User. Chacune va lire la table de liaison
        // « role_user » pour savoir si l'utilisateur porte ce rôle.
        if ($user->isDelegue() || $user->isPisteur() || $user->isPartner()) {
            // Rôle de terrain détecté => on refuse, en expliquant pourquoi.
            return LoginDenial::halting(self::MESSAGE);
        }

        // Aucun rôle interdit : cette règle laisse passer.
        // (Attention : « laisse passer » ne veut pas dire « autorisé ». Ça veut
        // dire « moi, je n'ai rien à redire ». Les autres règles ont encore leur
        // mot à dire — c'est LoginGuard qui les enchaîne.)
        return null;
    }
}
