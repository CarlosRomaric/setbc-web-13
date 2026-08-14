<?php

namespace Database\Factories\Concerns;

/**
 * ============================================================================
 *  UN NUMÉRO DE TÉLÉPHONE QUI POURRAIT EXISTER POUR DE VRAI
 * ============================================================================
 *
 * ⚠️ POURQUOI CE TRAIT EXISTE — UN TEST QUI ÉCHOUAIT UNE FOIS SUR MILLE.
 *
 * Les factories tiraient « numerify('##########') », c'est-à-dire DIX CHIFFRES
 * QUELCONQUES. Elles fabriquaient donc des numéros qui ne peuvent pas exister en
 * production : commençant par 2, par 9, par 3…
 *
 * Une fois sur mille environ, le tirage commençait par « 225 ». Or la
 * normalisation des requêtes Mobile Money (MobileMoneyRequest) retire l'indicatif
 * ivoirien « 225 » en tête de numéro : le numéro tombait à sept chiffres, la règle
 * « digits:10 » le refusait, et MobileMoneyOtpVerifyTest échouait — **au hasard**,
 * sans que personne n'ait rien changé.
 *
 * Un test qui échoue au hasard est pire qu'un test manquant : il apprend à
 * l'équipe à ignorer le rouge.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CE N'EST PAS UN CONTOURNEMENT
 * ----------------------------------------------------------------------------
 *
 * On aurait pu « réparer » la normalisation à la place. Mais le vrai défaut était
 * ici : **une factory doit produire des données fidèles au réel.** Celle-ci ne
 * l'était pas, et elle mettait le code face à une situation impossible.
 *
 * Bénéfice au-delà du test qui a levé le lièvre : TOUS les tests manipulant un
 * numéro travaillent désormais sur des numéros plausibles.
 *
 * ----------------------------------------------------------------------------
 *  LE PLAN DE NUMÉROTATION IVOIRIEN
 * ----------------------------------------------------------------------------
 *
 * Depuis la renumérotation, un mobile ivoirien fait DIX chiffres et commence par
 * l'un de ces trois préfixes d'opérateur — ce sont exactement ceux que
 * l'application reconnaît elle-même (voir Purchase::mobileMoneyOperator) :
 *
 *      01 -> Moov        05 -> MTN        07 -> Orange
 *
 * ⚠️ « 22 » N'EST PAS UN PRÉFIXE ATTRIBUÉ. C'est ce qui rend la normalisation
 * sûre en production, et c'est pourquoi il ne faut PAS ajouter « 22 » ici : on
 * réintroduirait exactement le tirage qui rendait le test instable.
 */
trait GenereUnNumeroIvoirien
{
    /** Les trois préfixes mobiles attribués en Côte d'Ivoire. */
    private const PREFIXES_MOBILES = ['01', '05', '07'];

    /**
     * Un numéro mobile ivoirien plausible : dix chiffres, préfixe réel.
     *
     * ⚠️ Pas de « unique() », et c'est réfléchi. L'espace de tirage compte
     * 3 × 10^8 valeurs, alors qu'un test crée quelques dizaines de lignes à la
     * fois (les transactions sont annulées entre deux tests). Le risque de
     * collision est négligeable, là où « unique() » ferait grossir un état partagé
     * pendant toute la durée de la suite.
     *
     * ⚠️ « farmers.phone » porte pourtant une contrainte d'UNICITÉ en base : si un
     * jour un test crée des milliers de producteurs d'un coup, c'est ici qu'il
     * faudra revenir.
     */
    public function numeroIvoirien(): string
    {
        return $this->faker->randomElement(self::PREFIXES_MOBILES)
            . $this->faker->numerify('########');
    }
}
