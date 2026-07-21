<?php

namespace App\Services\Auth;

/**
 * ============================================================================
 *  « QUE M'A-T-ON TAPÉ DANS LE CHAMP DE CONNEXION ? »
 * ============================================================================
 *
 * Le formulaire de connexion de SETBC n'a qu'UN SEUL champ pour s'identifier,
 * intitulé « login ». L'utilisateur y met ce qu'il veut :
 *
 *      0708091011          -> son numéro de téléphone
 *      jean@exemple.com    -> son adresse e-mail
 *      jdupont             -> son nom d'utilisateur
 *
 * Sauf que Laravel, lui, a besoin de savoir dans QUELLE COLONNE de la base il
 * doit aller chercher. On doit donc lui dire explicitement :
 *
 *      ['phone' => '0708091011', 'password' => '...']
 *
 * Le rôle de cette classe est exactement là : deviner de quoi il s'agit, et
 * produire le tableau que Laravel attend.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'IL FAUT REMARQUER : IL N'Y A PAS DE « Request » ICI
 * ----------------------------------------------------------------------------
 *
 * Cette classe ne reçoit PAS l'objet Request (la requête HTTP). Elle reçoit deux
 * simples chaînes de caractères. C'est délibéré, et c'est ce qui la rend
 * facile à tester : pas besoin de simuler une requête web, on appelle
 * directement resolve('jdupont', 'secret') et on regarde le tableau obtenu.
 *
 * Règle générale à retenir : plus une classe dépend de choses « lourdes »
 * (HTTP, base de données, Redis, e-mails), plus elle est pénible à tester.
 * Quand on peut, on lui passe juste les données dont elle a besoin.
 *
 * Voir tests/Unit/Auth/CredentialResolverTest.php : 4 tests, aucune base.
 */
class CredentialResolver
{
    /**
     * @param string|null $login    Ce que l'utilisateur a tapé dans le champ « login ».
     * @param string|null $password Son mot de passe (on ne fait que le recopier).
     * @return array Le tableau d'identifiants attendu par auth()->attempt().
     */
    public function resolve(?string $login, ?string $password): array
    {
        // 1) Que des chiffres ? C'est un numéro de téléphone.
        //    is_numeric('0708091011') vaut true.
        if (is_numeric($login)) {
            return ['phone' => $login, 'password' => $password];
        }

        // 2) Est-ce une adresse e-mail VALIDE ?
        //    filter_var(..., FILTER_VALIDATE_EMAIL) est une fonction native de PHP
        //    qui vérifie la forme de l'adresse. On ne bricole surtout pas ça à la
        //    main avec un « est-ce qu'il y a un @ dedans ? » : les vraies règles
        //    des adresses e-mail sont bien plus tordues qu'il n'y paraît.
        if (filter_var($login, FILTER_VALIDATE_EMAIL)) {
            return ['email' => $login, 'password' => $password];
        }

        // 3) Ni l'un ni l'autre : on considère que c'est un nom d'utilisateur.
        //    C'est le cas « par défaut », celui qui attrape tout le reste.
        return ['username' => $login, 'password' => $password];
    }
}
