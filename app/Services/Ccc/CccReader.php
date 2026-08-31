<?php

namespace App\Services\Ccc;

/**
 * ============================================================================
 *  CE QU'ON SAIT DEMANDER AU RÉFÉRENTIEL DU CONSEIL
 * ============================================================================
 *
 * Trois questions, et trois seulement :
 *
 *   1. quels agréments existent pour cette campagne, et où en sont-ils ?  (SYDORE)
 *   2. qui sont ces opérateurs ?                                          (SICOPS)
 *   3. qui les gère cette campagne-là ?                                   (SICOPS)
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UNE INTERFACE
 * ----------------------------------------------------------------------------
 *
 * Le référentiel du Conseil n'est atteignable que depuis le serveur SETBC de
 * production, à travers un serveur lié SQL Server, lui-même derrière un VPN.
 * Si le code de l'import appelait directement la base, alors :
 *
 *   - aucun test ne pourrait tourner sans VPN ni SQL Server ;
 *   - le poste de développement, qui est sous MySQL, planterait au démarrage ;
 *   - il serait impossible de rejouer un cas précis (« un opérateur inactif »,
 *     « un gérant sans email ») sans aller trafiquer une base distante.
 *
 * Avec ce contrat, la suite de tests fournit une autre implémentation qui range
 * ses réponses dans un tableau PHP. Le reste du code n'y voit que du feu.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE LES IMPLÉMENTATIONS DOIVENT GARANTIR
 * ----------------------------------------------------------------------------
 *
 * Les valeurs rendues sont DÉJÀ propres :
 *
 *   - plus d'espaces de remplissage : plusieurs colonnes du Conseil sont des
 *     `nchar`, donc complétées à droite par des espaces (« SC020301  »). Le
 *     RTRIM est fait à la source, dans le SQL, pour que ce piège ne franchisse
 *     jamais la frontière de ce contrat ;
 *   - les dates stockées en texte sont converties. Le Conseil en a de deux
 *     sortes, dans deux formats différents (« JJ/MM/AAAA » et « AAAAMMJJ ») —
 *     dont l'un ne se trie même pas correctement en tant que texte.
 *
 * Voir docs/linked-servers/SICOPS.md § 5 pour l'inventaire complet des pièges.
 */
interface CccReader
{
    /**
     * Les demandes d'agrément de la campagne, quel que soit leur état.
     *
     * On lit TOUT, y compris ce qui est refusé ou en attente : c'est la seule
     * façon de repérer qu'un agrément vient d'être accordé. SYDORE n'a pas de
     * colonne de dernière modification et remplit `date_agrement` SUR PLACE ;
     * un filigrane sur la date de dépôt raterait toutes les décisions, prises
     * des semaines après le dépôt.
     *
     * @return array<int, array<string, mixed>> Clés : Agrement_id, CODE_OP,
     *         CAM_CODE, camp_encours, DATE_demande, validation_agrement,
     *         date_agrement, control_agrem, DELEG_ID, CODE_DEPART, nbre_product.
     */
    public function agrementsCampagne(int $campagne): array;

    /**
     * Les opérateurs correspondant à ces codes.
     *
     * @param array<int, string> $codesOp
     * @return array<string, array<string, mixed>> Indexé par CODE_OP.
     */
    public function operateurs(array $codesOp): array;

    /**
     * Le gérant de chaque opérateur pour cette campagne.
     *
     * Un opérateur peut en présenter plusieurs. L'implémentation renvoie ALORS
     * toutes les lignes : c'est à l'appelant de décider, et de refuser de
     * choisir au hasard quand l'ambiguïté demeure.
     *
     * @param array<int, string> $codesOp
     * @return array<string, array<int, array<string, mixed>>> Indexé par CODE_OP.
     */
    public function gerants(array $codesOp, int $campagne): array;
}
