<?php

namespace App\Services\Ccc;

/**
 * ============================================================================
 *  ALLER CHERCHER UNE PIÈCE JUSTIFICATIVE CHEZ LE CONSEIL
 * ============================================================================
 *
 * SICOPS ne stocke PAS les documents. Ses colonnes `chem_rc`, `chem_dfe`,
 * `chem_pi_rect`, `chem_pi_verso`, `chem_image` ne contiennent que des CHEMINS
 * vers des fichiers posés sur un serveur du Conseil.
 *
 * Ce contrat dit « donne-moi les octets qui sont au bout de ce chemin ». Il ne
 * dit pas COMMENT : partage réseau monté, service HTTP interne, ou rien du tout
 * tant que l'accès n'est pas ouvert. C'est tout l'intérêt d'une interface — le
 * jour où l'équipe DATA-VM-2 nous dira par quel bout prendre ces fichiers, une
 * seule classe sera à écrire, et rien d'autre ne bougera.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI RENVOYER null PLUTÔT QUE LEVER UNE EXCEPTION
 * ----------------------------------------------------------------------------
 *
 * Un document manquant n'est pas une panne : c'est une situation ordinaire d'un
 * fonds documentaire vieux de plusieurs campagnes. Le traiter par exception
 * obligerait l'appelant à entourer chaque récupération d'un try/catch, et la
 * moindre distraction ferait tomber tout un lot pour un seul scan absent.
 *
 * C'est le même parti pris que PanelysPushClient, qui renvoie une enveloppe
 * plutôt que de lancer des exceptions.
 */
interface CccDocumentFetcher
{
    /**
     * Récupère le document désigné par ce chemin du Conseil.
     *
     * @param string|null $cheminCcc Valeur brute d'une colonne `chem_*`.
     * @return CccDocument|null null si le chemin est vide, le fichier absent ou illisible.
     */
    public function recuperer(?string $cheminCcc): ?CccDocument;

    /** Cette implémentation sait-elle réellement aller chercher quelque chose ? */
    public function estDisponible(): bool;
}
