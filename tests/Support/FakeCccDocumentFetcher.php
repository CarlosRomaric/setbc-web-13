<?php

namespace Tests\Support;

use App\Services\Ccc\CccDocument;
use App\Services\Ccc\CccDocumentFetcher;

/**
 * Un faux récupérateur de pièces justificatives.
 *
 * Par défaut il rend un PNG minuscule mais VALIDE pour tout chemin non vide :
 * cela suffit aux contrôles de type, qui reniflent les octets et non
 * l'extension. Les réglages publics permettent de rejouer précisément les cas
 * qui doivent faire écarter une coopérative.
 */
class FakeCccDocumentFetcher implements CccDocumentFetcher
{
    /** Un PNG 1x1 authentique — finfo doit y reconnaître « image/png ». */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    /** Chemins pour lesquels on ne rend rien (fichier absent du partage). */
    public $introuvables = [];

    /** Chemins rendus au-delà de la taille autorisée. */
    public $tropVolumineux = [];

    /** Chemins rendus sous forme de PDF (refusé pour une pièce d'identité). */
    public $enPdf = [];

    /** À false, plus rien n'est joignable : c'est le partage coupé. */
    public $disponible = true;

    public function estDisponible(): bool
    {
        return $this->disponible;
    }

    public function recuperer(?string $cheminCcc): ?CccDocument
    {
        $chemin = trim((string) $cheminCcc);

        if ($chemin === '' || !$this->disponible || in_array($chemin, $this->introuvables, true)) {
            return null;
        }

        if (in_array($chemin, $this->enPdf, true)) {
            return new CccDocument("%PDF-1.4\n%\xE2\xE3\xCF\xD3\n", 'application/pdf', $chemin);
        }

        $contenu = base64_decode(self::PNG);

        if (in_array($chemin, $this->tropVolumineux, true)) {
            // On dépasse franchement les 2 048 Ko admis par le formulaire.
            $contenu .= str_repeat('0', 3 * 1024 * 1024);
        }

        return new CccDocument($contenu, 'image/png', $chemin);
    }
}
