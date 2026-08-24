<?php

namespace App\Services\Ccc;

/**
 * ============================================================================
 *  REMETTRE D'APLOMB LES TÉLÉPHONES ET LES EMAILS DU CONSEIL
 * ============================================================================
 *
 * Les colonnes `OPERATEURS.CONTACT` et `GERANT_OP.TELEPHONE` sont du texte
 * libre, remplies à la main sur des années. On y trouve, en vrac :
 *
 *      « 0707070707 »      « 07 07 07 07 07 »     « +225 07 07 07 07 07 »
 *      « 2250707070707 »   « 07-07-07-07-07 »     « 07070707 / 05050505 »
 *
 * Cette classe ne fait aucune entrée-sortie : c'est du calcul pur, donc
 * facilement et abondamment testable.
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE QUE L'ON REFUSE D'ASSOUPLIR
 * ----------------------------------------------------------------------------
 *
 * Un numéro ivoirien valide compte AUJOURD'HUI dix chiffres et commence par
 * 01, 05 ou 07. C'est exactement ce qu'exige SignupStepTwoRequest.
 *
 * ⚠️ On trouve dans le référentiel des numéros à HUIT chiffres, hérités d'avant
 * la renumérotation. La tentation est grande de les « réparer » en leur
 * ajoutant le préfixe qui va bien. Il ne faut surtout pas.
 *
 * Le numéro du gérant devient l'IDENTIFIANT DE CONNEXION du compte coopérative,
 * et son mot de passe initial, et le destinataire du SMS d'activation (voir
 * App\Nova\Actions\ValidateCooperative). Deviner un préfixe, c'est risquer de
 * créer un compte sur le téléphone d'un inconnu, et de lui envoyer les
 * identifiants d'une coopérative qui n'est pas la sienne.
 *
 * Un numéro qu'on ne sait pas lire fait donc écarter la coopérative, avec un
 * motif explicite. Un humain la reprendra — c'est très exactement le genre de
 * cas où l'automatisation doit s'arrêter et passer la main.
 */
class CccContactNormalizer
{
    /** Les préfixes de mobile en vigueur en Côte d'Ivoire. */
    private const PREFIXES = ['01', '05', '07'];

    /**
     * Tous les numéros exploitables contenus dans une chaîne, dans l'ordre.
     *
     * @return array<int, string> Numéros à dix chiffres, sans espaces.
     */
    public function mobiles(?string $brut): array
    {
        $brut = trim((string) $brut);

        if ($brut === '') {
            return [];
        }

        // On sépare d'abord sur ce qui sépare VRAIMENT deux numéros. Les tirets,
        // points et espaces, eux, décorent un numéro unique : les traiter comme
        // des séparateurs découperait « 07-07-07-07-07 » en cinq morceaux.
        $morceaux = preg_split('#[/;,\n\r]+#', $brut);

        $numeros = [];

        foreach ($morceaux as $morceau) {
            $numero = $this->normaliserUn($morceau);

            if ($numero !== null && !in_array($numero, $numeros, true)) {
                $numeros[] = $numero;
            }
        }

        return $numeros;
    }

    /** Le premier numéro exploitable, ou null s'il n'y en a aucun. */
    public function premierMobile(?string $brut): ?string
    {
        $numeros = $this->mobiles($brut);

        return $numeros === [] ? null : $numeros[0];
    }

    /**
     * Une adresse email utilisable, ou null.
     *
     * Les colonnes email du Conseil sont des `nchar`, donc complétées par des
     * espaces à droite ; le RTRIM est déjà fait à la lecture, mais on ne s'y fie
     * pas — cette classe doit rester utilisable sur des valeurs brutes.
     */
    public function email(?string $brut): ?string
    {
        $email = strtolower(trim((string) $brut));

        if ($email === '') {
            return null;
        }

        return filter_var($email, FILTER_VALIDATE_EMAIL) === false ? null : $email;
    }

    /**
     * Fabrique une adresse déterministe pour un rôle donné.
     *
     * ⚠️ CETTE ADRESSE NE REÇOIT RIEN, et le domaine par défaut n'est pas
     * routable. Elle n'existe que parce que le formulaire exige un `email_pca`
     * valide, unique et différent de celui du gérant, alors que le Conseil ne
     * détient aucun email pour le PCA.
     *
     * Déterministe à partir du matricule, donc : unique par coopérative, stable
     * d'un passage à l'autre (rejouer l'import ne fabrique pas une deuxième
     * adresse), et forcément différente de celle du gérant grâce au rôle.
     */
    public function emailFabrique(string $role, string $matricule, string $domaine): string
    {
        return strtolower($role.'.'.$matricule).'@'.$domaine;
    }

    /** Normalise un seul candidat, ou null s'il n'est pas exploitable. */
    private function normaliserUn(string $morceau): ?string
    {
        $chiffres = preg_replace('/\D+/', '', $morceau);

        if ($chiffres === null || $chiffres === '') {
            return null;
        }

        // L'indicatif pays, écrit « +225 », « 00225 » ou « 225 » — tous devenus
        // « 00225 » ou « 225 » une fois les non-chiffres retirés.
        if (strpos($chiffres, '00225') === 0) {
            $chiffres = substr($chiffres, 5);
        } elseif (strlen($chiffres) > 10 && strpos($chiffres, '225') === 0) {
            // La longueur compte : « 2250707070707 » est bien un numéro préfixé,
            // alors qu'un hypothétique numéro local commençant par 225 ne le
            // serait pas. Aucun préfixe mobile ne commence par 2, mais mieux
            // vaut ne retirer l'indicatif que s'il reste quelque chose derrière.
            $chiffres = substr($chiffres, 3);
        }

        if (strlen($chiffres) !== 10) {
            return null;
        }

        if (!in_array(substr($chiffres, 0, 2), self::PREFIXES, true)) {
            return null;
        }

        return $chiffres;
    }
}
