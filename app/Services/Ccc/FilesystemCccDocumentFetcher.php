<?php

namespace App\Services\Ccc;

use Illuminate\Support\Facades\Log;

/**
 * ============================================================================
 *  LES DOCUMENTS DU CONSEIL, LUS SUR UN PARTAGE MONTÉ
 * ============================================================================
 *
 * Le Conseil stocke ses chemins du point de vue de SES serveurs, sous forme
 * Windows :
 *
 *     D:\SICOPS\documents\operateurs\SC070965\rc.pdf
 *
 * Chez nous, le même fichier est sous un point de montage :
 *
 *     /mnt/sicops/documents/operateurs/SC070965/rc.pdf
 *
 * Cette classe fait la traduction : elle retire le préfixe distant configuré,
 * retourne les antislashs, et recolle le reste sur la racine locale.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN GARDE ANTI-REMONTÉE, SUR DES CHEMINS VENUS D'UNE BASE DE CONFIANCE
 * ----------------------------------------------------------------------------
 *
 * Un chemin contenant « ../../../ » ferait sortir la lecture du partage et
 * pourrait atteindre n'importe quel fichier lisible par l'application — un
 * fichier de configuration, une clé.
 *
 * On pourrait se dire que le risque est nul : ces chemins viennent d'une base de
 * données du Conseil, pas d'un formulaire public. C'est un raisonnement à ne
 * jamais tenir. Ces valeurs ont bien été SAISIES par quelqu'un, quelque part, et
 * une base de données n'est pas un certificat d'innocuité. Le contrôle coûte
 * trois lignes ; s'en passer coûterait beaucoup plus cher, une seule fois.
 *
 * On vérifie donc, APRÈS résolution du chemin réel, qu'on est toujours à
 * l'intérieur de la racine autorisée.
 */
class FilesystemCccDocumentFetcher implements CccDocumentFetcher
{
    /** @var string Racine locale du partage. */
    private $racine;

    /** @var string Préfixe à retirer des chemins stockés par le Conseil. */
    private $prefixeDistant;

    public function __construct(?string $racine, string $prefixeDistant = '')
    {
        $this->racine = $racine === null ? '' : rtrim($racine, '/');
        $this->prefixeDistant = $prefixeDistant;
    }

    public function estDisponible(): bool
    {
        return $this->racine !== '' && is_dir($this->racine);
    }

    public function recuperer(?string $cheminCcc): ?CccDocument
    {
        $cheminCcc = trim((string) $cheminCcc);

        if ($cheminCcc === '' || !$this->estDisponible()) {
            return null;
        }

        $chemin = $this->traduire($cheminCcc);

        if ($chemin === null) {
            return null;
        }

        $contenu = @file_get_contents($chemin);

        if ($contenu === false || $contenu === '') {
            Log::warning('CCC : document illisible ou vide', ['chemin_ccc' => $cheminCcc]);

            return null;
        }

        return new CccDocument($contenu, $this->typeReel($contenu), $cheminCcc);
    }

    /**
     * Traduit un chemin du Conseil en chemin local, ou null s'il sort de la racine.
     */
    private function traduire(string $cheminCcc): ?string
    {
        $relatif = str_replace('\\', '/', $cheminCcc);

        // Le préfixe distant est comparé sans tenir compte de la casse : Windows
        // ne la distingue pas, et les chemins saisis alternent « D:\ » et « d:\ ».
        if ($this->prefixeDistant !== '') {
            $prefixe = str_replace('\\', '/', $this->prefixeDistant);

            if (stripos($relatif, $prefixe) === 0) {
                $relatif = substr($relatif, strlen($prefixe));
            }
        }

        // Une lettre de lecteur résiduelle (« D:/ ») n'a aucun sens chez nous.
        $relatif = preg_replace('#^[A-Za-z]:/#', '', $relatif);
        $relatif = ltrim((string) $relatif, '/');

        $candidat = $this->racine.'/'.$relatif;
        $reel = realpath($candidat);

        if ($reel === false) {
            Log::warning('CCC : document introuvable', [
                'chemin_ccc' => $cheminCcc,
                'chemin_local' => $candidat,
            ]);

            return null;
        }

        // LE garde. realpath() a résolu les « .. » ; si le résultat n'est plus
        // sous la racine, le chemin cherchait à en sortir.
        $racineReelle = realpath($this->racine);

        if ($racineReelle === false || strpos($reel, $racineReelle.DIRECTORY_SEPARATOR) !== 0) {
            Log::error('CCC : chemin de document hors du partage autorisé — lecture refusée', [
                'chemin_ccc' => $cheminCcc,
                'chemin_resolu' => $reel,
            ]);

            return null;
        }

        return $reel;
    }

    /**
     * Le type réel du fichier, déduit de ses premiers octets.
     *
     * ⚠️ Jamais de l'extension. Un « piece.jpg » qui contient un PDF est un cas
     * banal dans un fonds constitué sur des années, et le formulaire refuse un
     * PDF en guise de pièce d'identité (règle `image`). Se fier au nom
     * laisserait donc passer ce que la saisie humaine aurait refusé.
     */
    private function typeReel(string $contenu): string
    {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);

        if ($finfo === false) {
            return 'application/octet-stream';
        }

        $mime = finfo_buffer($finfo, $contenu);
        finfo_close($finfo);

        return $mime === false ? 'application/octet-stream' : $mime;
    }
}
