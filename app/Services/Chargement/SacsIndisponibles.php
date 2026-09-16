<?php

namespace App\Services\Chargement;

use RuntimeException;

/**
 * Un ou plusieurs sacs sélectionnés ne peuvent plus partir dans ce chargement
 * — le plus souvent parce qu'un autre chargement (scan ou constitution depuis
 * les achats) les a pris entre l'affichage et la validation.
 *
 * Porte la liste code => motif, pour que l'écran nomme chaque sac refusé et le
 * retire du brouillon. Levée à l'intérieur de la transaction : rien n'a été
 * enregistré.
 */
class SacsIndisponibles extends RuntimeException
{
    /** @var array<string, string> */
    private array $motifs;

    public function __construct(array $motifs)
    {
        $this->motifs = $motifs;

        $apercu = [];
        foreach (array_slice($motifs, 0, 5, true) as $code => $motif) {
            $apercu[] = "{$code} ({$motif})";
        }

        parent::__construct(sprintf(
            '%d sac(s) ne sont plus disponibles : %s%s. Aucun sac n\'a été chargé.',
            count($motifs),
            implode(', ', $apercu),
            count($motifs) > 5 ? '…' : ''
        ));
    }

    /** @return array<string, string> code => motif */
    public function motifs(): array
    {
        return $this->motifs;
    }
}
