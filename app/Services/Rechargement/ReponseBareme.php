<?php

namespace App\Services\Rechargement;

/**
 * ============================================================================
 *  LA RÉPONSE DE LA PASSERELLE AU CALCUL DES FRAIS, LUE CORRECTEMENT
 * ============================================================================
 *
 * Cette classe répond à UNE question, et c'est la question qui décide du sort
 * d'une demande de rechargement :
 *
 *     « ce barème-là permettra-t-il à la demande d'arriver chez Panelys ? »
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CETTE CLASSE EXISTE
 * ----------------------------------------------------------------------------
 *
 * L'API calculateFeesByAccount répond TOUJOURS « status: false », qu'elle ait
 * abouti ou non. Ce champ ne distingue donc rien, et c'est le piège : on le lit
 * comme un drapeau de succès alors qu'il n'en est pas un.
 *
 * Ce qui distingue réellement les deux cas se trouve DANS « object ». Trois
 * formes ont été observées en production :
 *
 *   A │ "object": null
 *     │ → la demande n'arrive PAS chez Panelys
 *     │
 *   B │ "object": { "feesCode": "null", "fees": null }
 *     │ → la demande n'arrive PAS chez Panelys
 *     │ (noter « null » entre guillemets : c'est la CHAÎNE, pas le null JSON)
 *     │
 *   C │ "object": { "feesCode": "4729161586", "fees": 0 }
 *     │ → la demande arrive bien chez Panelys
 *
 * ⚠️ A ET B SONT INDISCERNABLES DE C DANS L'ANCIEN CODE. Le composant ne lisait
 * que « fees », et format_amount(null) comme format_amount(0) rendent « 0 ».
 * Deux demandes identiques à l'écran, au montant près : l'une aboutissait,
 * l'autre non, et rien en base ne gardait la différence. C'est l'angle mort qui
 * a rendu l'incident invisible.
 *
 * ----------------------------------------------------------------------------
 *  DEUX PIÈGES QUE CETTE CLASSE DÉSAMORCE
 * ----------------------------------------------------------------------------
 *
 * 1. « fees: 0 » EST UNE VALEUR VALIDE. Aucun frais n'est applicable au
 *    rechargement par banque : zéro est le barème NOMINAL, pas une absence. Un
 *    test de vérité — if ($fees) — rejetterait donc le cas qui marche. On teste
 *    la PRÉSENCE, jamais la valeur.
 *
 * 2. « feesCode » ARRIVE PARFOIS COMME LA CHAÎNE "null". Une chaîne de quatre
 *    caractères est « non vide » pour PHP : is_null() et empty() la laissent
 *    toutes deux passer. Il faut l'écarter nommément.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CETTE CLASSE NE FAIT PAS
 * ----------------------------------------------------------------------------
 *
 * Elle ne décide pas d'envoyer ou non la demande. Elle dit ce qu'elle lit, et
 * l'appelant en fait ce qu'il veut : l'enregistrer, prévenir l'utilisateur,
 * proposer une relance. Une classe qui répond à une question n'a pas à décider
 * de la suite.
 */
class ReponseBareme
{
    /**
     * Le contenu de « object », déjà extrait — ou null s'il était absent.
     *
     * @var object|null
     */
    private ?object $contenu;

    private function __construct(?object $contenu)
    {
        $this->contenu = $contenu;
    }

    /**
     * Construit la lecture à partir de ce que le client HTTP a rendu.
     *
     * L'argument est volontairement non typé : selon le chemin parcouru, on
     * reçoit un stdClass, un tableau, ou null quand l'appel a échoué avant
     * d'obtenir la moindre réponse. Les trois doivent être acceptés sans
     * exception — un diagnostic ne doit jamais ajouter une panne à la panne.
     *
     * @param  mixed  $reponse  La réponse brute de calculateFeesByAccount.
     */
    public static function depuis($reponse): self
    {
        // Rien du tout : appel en échec, passerelle injoignable, timeout.
        if (! is_object($reponse) && ! is_array($reponse)) {
            return new self(null);
        }

        $reponse = (object) $reponse;

        // « object » absent de la réponse, ou présent mais nul (forme A).
        if (! isset($reponse->object)) {
            return new self(null);
        }

        // La passerelle rend un objet ; un tableau reste possible selon le
        // décodage, on le normalise plutôt que de supposer.
        if (! is_object($reponse->object) && ! is_array($reponse->object)) {
            return new self(null);
        }

        return new self((object) $reponse->object);
    }

    /**
     * LE PRÉDICAT. Ce barème permettra-t-il à la demande d'atteindre Panelys ?
     *
     * Constat de production : la demande est bien remise à PUSH lorsque
     * « object » est non nul ET que « feesCode » et « fees » sont tous deux
     * renseignés. Les trois conditions sont nécessaires ; aucune ne suffit.
     */
    public function estExploitable(): bool
    {
        return $this->contenu !== null
            && $this->feesCode() !== null
            && $this->fraisSontRenseignes();
    }

    /**
     * Le code de barème, ou null s'il n'y en a pas de réel.
     *
     * C'est la seule trace qui distingue une demande qui aboutira d'une demande
     * qui n'aboutira pas. On la conserve en base pour que le cas reste
     * reconstituable après coup — c'est précisément ce qui manquait.
     */
    public function feesCode(): ?string
    {
        $code = $this->contenu->feesCode ?? null;

        if ($code === null) {
            return null;
        }

        $code = trim((string) $code);

        // ⚠️ La chaîne « null » n'est PAS un code. Voir le piège n° 2 en tête
        // de classe : elle traverse is_null() et empty() sans encombre.
        if ($code === '' || strcasecmp($code, 'null') === 0) {
            return null;
        }

        return $code;
    }

    /**
     * Le montant des frais, ramené à un entier.
     *
     * Zéro quand la passerelle ne rend rien d'exploitable : aucun frais n'étant
     * applicable au rechargement par banque, c'est le repli juste — et il est
     * sans effet sur le montant, qui passe alors tel quel.
     */
    public function frais(): int
    {
        return $this->fraisSontRenseignes() ? (int) $this->contenu->fees : 0;
    }

    /**
     * La réponse brute de « object », pour la trace et le diagnostic.
     *
     * @return object|null
     */
    public function contenu(): ?object
    {
        return $this->contenu;
    }

    /**
     * « fees » est-il RENSEIGNÉ — et non « vrai » ?
     *
     * Voir le piège n° 1 : zéro est le barème nominal du rechargement par
     * banque. Tester sa vérité rejetterait le cas qui fonctionne.
     */
    private function fraisSontRenseignes(): bool
    {
        $frais = $this->contenu->fees ?? null;

        return $frais !== null && is_numeric($frais);
    }
}
