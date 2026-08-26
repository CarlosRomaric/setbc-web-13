<?php

namespace App\Services\Ccc;

/**
 * Un document récupéré chez le Conseil : son contenu et ce qu'il est réellement.
 *
 * ⚠️ Le type est déterminé à partir des OCTETS, jamais de l'extension du nom de
 * fichier. Un fichier nommé « piece.jpg » qui contient un PDF est un cas banal
 * dans un fonds documentaire constitué sur des années ; se fier au nom
 * reviendrait à laisser passer un document que le formulaire aurait refusé.
 */
class CccDocument
{
    /** @var string Le contenu brut du fichier. */
    private $contenu;

    /** @var string Le type MIME déduit des octets. */
    private $mime;

    /** @var string Le chemin d'origine chez le Conseil, pour les traces. */
    private $origine;

    /**
     * Taille réelle du fichier, quand le contenu porté n'est qu'un extrait.
     *
     * Sert au cas du fichier trop volumineux : on ne rapatrie alors que ses
     * premiers octets — de quoi reconnaître son type — mais on doit pouvoir
     * dire sa vraie taille, sinon le motif de refus mentirait (« type
     * invalide » au lieu de « trop volumineux »).
     *
     * @var int|null
     */
    private $tailleReelleOctets;

    public function __construct(string $contenu, string $mime, string $origine = '', ?int $tailleReelleOctets = null)
    {
        $this->contenu = $contenu;
        $this->mime = $mime;
        $this->origine = $origine;
        $this->tailleReelleOctets = $tailleReelleOctets;
    }

    public function contenu(): string
    {
        return $this->contenu;
    }

    public function mime(): string
    {
        return $this->mime;
    }

    public function origine(): string
    {
        return $this->origine;
    }

    /** Taille en kilooctets — l'unité dans laquelle le formulaire exprime sa limite. */
    public function tailleKo(): float
    {
        return ($this->tailleReelleOctets ?? strlen($this->contenu)) / 1024;
    }

    /** L'extension qui correspond au type réel, ou null si le type n'est pas admis. */
    public function extension(): ?string
    {
        $connus = [
            'application/pdf' => 'pdf',
            'image/png' => 'png',
            'image/jpeg' => 'jpg',
        ];

        return $connus[$this->mime] ?? null;
    }

    public function estUneImage(): bool
    {
        return strpos($this->mime, 'image/') === 0;
    }
}
