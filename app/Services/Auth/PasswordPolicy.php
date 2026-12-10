<?php

namespace App\Services\Auth;

/**
 * ============================================================================
 *  LA RÈGLE UNIQUE DE SOLIDITÉ D'UN MOT DE PASSE
 * ============================================================================
 *
 * Cette classe répond à UNE question : « ce mot de passe est-il assez solide ? »
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI ELLE EXISTE : DEUX RÈGLES QUI SE CONTREDISAIENT
 * ----------------------------------------------------------------------------
 *
 * Avant, l'application appliquait DEUX politiques différentes selon le chemin
 * emprunté par l'utilisateur :
 *
 *   - réinitialisation par e-mail  -> majuscule + minuscule + chiffre + 8 car.
 *   - changement depuis son profil -> 8 caractères, n'importe lesquels
 *
 * Le problème n'est pas seulement l'incohérence : c'est que la règle stricte ne
 * protégeait RIEN. Un utilisateur bloqué par elle n'avait qu'à se connecter et
 * passer par son profil pour se choisir « abcdefgh ». La porte blindée avait une
 * fenêtre ouverte juste à côté.
 *
 * Leçon générale : une règle de sécurité qui n'est appliquée qu'à UN chemin sur
 * DEUX n'est pas une demi-sécurité — c'est une illusion de sécurité. Elle doit
 * vivre à un seul endroit, et être appelée par tous les chemins. C'est ce que
 * fait cette classe.
 *
 * ----------------------------------------------------------------------------
 *  AUCUNE DÉPENDANCE = TEST INSTANTANÉ
 * ----------------------------------------------------------------------------
 *
 * Pas de base de données, pas de requête HTTP, pas de session : on lui passe une
 * chaîne de caractères, elle répond vrai ou faux. Voir
 * tests/Unit/Auth/PasswordPolicyTest.php — les tests s'exécutent en quelques
 * millisecondes.
 */
class PasswordPolicy
{
    /** Longueur minimale exigée. */
    public const MIN_LENGTH = 8;

    /**
     * Le message affiché quand le mot de passe est refusé.
     *
     * Il est volontairement EXPLICITE sur ce qui est attendu. Un message vague
     * (« mot de passe invalide ») laisse l'utilisateur essayer au hasard : il
     * s'énerve, et finit par choisir quelque chose de médiocre mais accepté.
     */
    public const MESSAGE = 'Le mot de passe doit comporter au moins 8 caractères et inclure au moins une lettre majuscule, une lettre minuscule et un chiffre. Les mots trop courants (password, azerty, setbc…) suivis de chiffres sont refusés.';

    /**
     * Pentest Panelys 09/12/2026, V3 : les mots de passe essayés en premier par
     * une attaque. « Azerty123 » passe la règle majuscule + minuscule + chiffre ;
     * on refuse donc ces mots, suivis ou non de chiffres et de symboles.
     * Comparaison sur le mot entier, en minuscules : « Abcdefg1 » reste accepté.
     */
    public const COMMON_WORDS = [
        'password', 'passw0rd', 'motdepasse', 'azerty', 'azertyuiop', 'qwerty', 'qwertyuiop',
        'admin', 'administrateur', 'welcome', 'bienvenue', 'bonjour', 'soleil', 'changeme',
        'iloveyou', 'abcd', 'abc', 'test', 'user', 'utilisateur', 'secret',
        'setbc', 'panelys', 'cacao', 'cafe', 'abidjan', 'cooperative', 'delegue',
    ];

    /**
     * Ce mot de passe respecte-t-il la politique ?
     *
     * Le type « ?string » accepte aussi null (champ non rempli) : dans ce cas la
     * réponse est simplement « non ». On ne plante pas, on refuse.
     */
    public function isValid(?string $password): bool
    {
        if ($password === null) {
            return false;
        }

        // strlen compte les OCTETS, pas les caractères. Pour un mot de passe c'est
        // sans conséquence — un caractère accentué compte pour deux, ce qui ne fait
        // que rendre la règle légèrement plus permissive, jamais plus stricte.
        if (strlen($password) < self::MIN_LENGTH) {
            return false;
        }

        // preg_match cherche un motif et renvoie 1 s'il le trouve, 0 sinon.
        // On pose trois questions indépendantes :
        //   [A-Z] -> contient-il au moins une majuscule ?
        //   [a-z] -> au moins une minuscule ?
        //   [0-9] -> au moins un chiffre ?
        //
        // Pourquoi exiger un mélange ? Parce qu'un mot de passe de 8 lettres
        // minuscules n'offre que 26^8 combinaisons possibles. En y ajoutant
        // majuscules et chiffres, on passe à 62^8 — soit environ 3 000 fois plus
        // de tentatives nécessaires pour le deviner par force brute.
        $hasUppercase = preg_match('/[A-Z]/', $password);
        $hasLowercase = preg_match('/[a-z]/', $password);
        $hasDigit     = preg_match('/[0-9]/', $password);

        return $hasUppercase && $hasLowercase && $hasDigit && ! $this->isCommon($password);
    }

    /**
     * Un mot courant, entouré seulement de chiffres et de symboles ? Les
     * substitutions classiques (@→a, 0→o, 3→e, 1→i, $→s) sont ramenées à la
     * lettre avant comparaison : « P@ssw0rd1 » est « password ».
     */
    private function isCommon(string $password): bool
    {
        $lower = strtolower($password);
        $candidates = [
            // tel quel, sans ce qui entoure le mot
            preg_replace('/^[^a-z]+|[^a-z]+$/', '', $lower),
            // après remplacement des substitutions, chiffres de fin retirés d'abord
            preg_replace('/^[^a-z]+|[^a-z]+$/', '', strtr(preg_replace('/[0-9!?.#*_-]+$/', '', $lower), ['@' => 'a', '0' => 'o', '3' => 'e', '1' => 'i', '$' => 's', '5' => 's'])),
        ];

        foreach ($candidates as $word) {
            if (in_array($word, self::COMMON_WORDS, true)) {
                return true;
            }
        }

        return false;
    }
}
