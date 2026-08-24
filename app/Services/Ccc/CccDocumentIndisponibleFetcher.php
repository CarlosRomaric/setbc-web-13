<?php

namespace App\Services\Ccc;

/**
 * ============================================================================
 *  L'ACCÈS AUX DOCUMENTS DU CONSEIL N'EST PAS OUVERT
 * ============================================================================
 *
 * Ne récupère jamais rien. C'est l'implémentation PAR DÉFAUT, et elle le restera
 * tant que l'équipe DATA-VM-2 n'aura pas répondu à une question simple : les
 * chemins stockés dans `chem_rc`, `chem_dfe`, `chem_pi_rect`… sont-ils
 * atteignables depuis le serveur SETBC, et par quel moyen ?
 *
 * ----------------------------------------------------------------------------
 *  CE QUE ÇA PRODUIT, ET POURQUOI C'EST LE BON COMPORTEMENT
 * ----------------------------------------------------------------------------
 *
 * Chaque candidat est ignoré avec le motif « documents_indisponibles ». Aucune
 * demande n'est créée. L'import tourne pourtant de bout en bout : il rafraîchit
 * la table miroir, applique les règles d'éligibilité, résout les délégations et
 * les départements, et RAPPORTE tout cela.
 *
 * Autrement dit, tant que les documents manquent, la commande est un banc
 * d'essai grandeur nature de tout le reste : elle dit exactement combien de
 * coopératives seraient reprises, et pour quels motifs les autres ne le
 * seraient pas. C'est ce qui permet de corriger la table de correspondance des
 * départements AVANT que la première demande réelle ne soit créée.
 *
 * L'alternative — créer les demandes avec des documents fictifs — serait bien
 * pire : le back-office les refuserait une à une, et l'automate aurait fait
 * perdre plus de temps qu'il n'en fait gagner.
 */
class CccDocumentIndisponibleFetcher implements CccDocumentFetcher
{
    public function recuperer(?string $cheminCcc): ?CccDocument
    {
        return null;
    }

    public function estDisponible(): bool
    {
        return false;
    }
}
