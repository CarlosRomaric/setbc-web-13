<?php

namespace App\Services\Ccc;

use RuntimeException;

/**
 * Cette coopérative ne sera pas reprise, et voici pourquoi.
 *
 * ----------------------------------------------------------------------------
 *  UNE EXCEPTION QUI N'EST PAS UNE ERREUR
 * ----------------------------------------------------------------------------
 *
 * Être inéligible est l'issue NORMALE de la grande majorité des candidats :
 * matricule d'un traiteur et non d'une coopérative, coopérative déjà connue de
 * SETBC, département que la table de correspondance ne couvre pas encore,
 * document introuvable sur le partage…
 *
 * Le motif est une chaîne courte et stable (« departement_inconnu »,
 * « document_absent:photo_dfe ») parce qu'il est destiné à être COMPTÉ. C'est
 * l'histogramme de ces motifs, en fin d'exécution, qui pilote tout le travail
 * de mise au point : un motif qui ne diminue jamais désigne une correspondance
 * à compléter, pas une fatalité.
 *
 * D'où le choix de l'exception plutôt qu'un retour null : la construction d'une
 * demande traverse une dizaine d'étapes, chacune pouvant disqualifier le
 * candidat. Remonter un null à chaque niveau ferait perdre le motif en route,
 * et c'est précisément le motif qui a de la valeur.
 */
class CccIneligibleException extends RuntimeException
{
    /** @var string */
    private $motif;

    public function __construct(string $motif)
    {
        parent::__construct("Coopérative non reprise : {$motif}");

        $this->motif = $motif;
    }

    public function motif(): string
    {
        return $this->motif;
    }
}
