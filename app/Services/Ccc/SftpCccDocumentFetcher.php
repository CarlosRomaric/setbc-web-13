<?php

namespace App\Services\Ccc;

use Illuminate\Support\Facades\Log;
use phpseclib3\Net\SFTP;

/**
 * ============================================================================
 *  LES PIÈCES DU CONSEIL, RÉCUPÉRÉES PAR SFTP
 * ============================================================================
 *
 * SICOPS ne stocke pas les fichiers, seulement des chemins. Le Conseil les
 * expose sur un serveur SFTP dédié ; c'est par là qu'on va les chercher.
 *
 * ----------------------------------------------------------------------------
 *  DEUX ÉCRITURES DE CHEMIN, PAS UNE
 * ----------------------------------------------------------------------------
 *
 * Les colonnes `chem_*` ne contiennent pas un format, mais deux — et le second
 * ne ressemble pas du tout à un chemin :
 *
 *   1. le chemin absolu Windows, tel qu'on l'attend :
 *          C:\Sites\SYDORE\testkko.jpg
 *
 *   2. une forme COMPOSITE « fichier;dossier », où les deux moitiés sont
 *      inversées par rapport à un chemin ordinaire :
 *          IMG-20230920-WA0049.jpg;C:\WebDev21\TmpUpload
 *      soit le fichier « IMG-20230920-WA0049.jpg » dans « C:\WebDev21\TmpUpload ».
 *
 * Cette seconde forme est un artefact de l'outil de téléversement du Conseil.
 * Elle n'est pas anecdotique : elle représente la majorité des chemins
 * réellement renseignés. La lire comme un chemin ordinaire donnerait un nom de
 * fichier absurde, et la pièce serait déclarée introuvable.
 *
 * Trois racines Windows différentes coexistent par ailleurs (`C:\Sites\`,
 * `C:\Mes Sites\`, `E:\web_files\`), d'où une liste de préfixes à retirer
 * plutôt qu'un préfixe unique.
 *
 * ----------------------------------------------------------------------------
 *  UNE SEULE CONNEXION POUR TOUT LE LOT
 * ----------------------------------------------------------------------------
 *
 * Une coopérative, c'est jusqu'à huit pièces. Ouvrir une session SFTP par
 * fichier multiplierait par huit le coût d'une poignée de main SSH — sur vingt
 * coopératives par passage, cela ferait cent soixante connexions. La session est
 * donc ouverte à la première demande, puis conservée.
 *
 * ----------------------------------------------------------------------------
 *  ON REGARDE LA TAILLE AVANT DE TÉLÉCHARGER
 * ----------------------------------------------------------------------------
 *
 * ⚠️ Le formulaire refuse au-delà de 2 Mo. Rapatrier un fichier de 40 Mo pour
 * le rejeter ensuite serait absurde sur une liaison lente : on interroge donc
 * la taille d'abord, et on ne télécharge que ce qui a une chance d'être accepté.
 */
class SftpCccDocumentFetcher implements CccDocumentFetcher
{
    /**
     * Toutes les pièces du dépôt portent cette extension.
     *
     * ⚠️ NON PAS parce que le Conseil convertirait ce qu'il reçoit — c'est ce
     * qu'on a d'abord cru. Vérifié le 2026-10-07 sur 35 423 fichiers et les
     * pièces de 142 coopératives : la copie qui alimente le dépôt ne prend QUE
     * les fichiers déjà en « .jpeg ». Les « .jpg », « .png » et « .pdf »
     * enregistrés en base n'y sont jamais, sous aucun nom (0 sur 304 « .jpg »).
     * La demande d'étendre la copie à ces extensions a été faite au Conseil ce
     * jour-là. La variante « .jpeg » essayée en second reste utile : elle ne
     * coûte qu'un stat et rattrapera une conversion si elle apparaît un jour.
     */
    private const EXTENSION_DU_DEPOT = 'jpeg';

    /** @var array<string, mixed> */
    private $config;

    /** @var SFTP|null Session ouverte à la première demande, puis conservée. */
    private $session = null;

    /** @var bool La connexion a déjà échoué : inutile de la retenter à chaque pièce. */
    private $connexionPerdue = false;

    /**
     * @param array{hote:string, port:int, utilisateur:string, motdepasse:string,
     *              racine:string, taille_max_ko:float} $config
     */
    public function __construct(array $config)
    {
        $this->config = $config;
    }

    public function estDisponible(): bool
    {
        return !empty($this->config['hote'])
            && !empty($this->config['utilisateur'])
            && !$this->connexionPerdue;
    }

    public function recuperer(?string $cheminCcc): ?CccDocument
    {
        $cheminCcc = trim((string) $cheminCcc);

        if ($cheminCcc === '' || !$this->estDisponible()) {
            return null;
        }

        $candidats = $this->candidats($cheminCcc);

        if ($candidats === []) {
            return null;
        }

        $sftp = $this->session();

        if ($sftp === null) {
            return null;
        }

        try {
            // La taille d'abord : on ne rapatrie pas 40 Mo pour les refuser.
            $distant = null;
            $taille = false;

            foreach ($candidats as $candidat) {
                $t = $sftp->filesize($candidat);

                if ($t !== false) {
                    $distant = $candidat;
                    $taille = $t;
                    break;
                }
            }

            if ($distant === null) {
                Log::warning('CCC/SFTP : pièce introuvable', [
                    'chemin_ccc' => $cheminCcc,
                    'essais' => $candidats,
                ]);

                return null;
            }

            $maxOctets = (float) $this->config['taille_max_ko'] * 1024;

            if ($taille > $maxOctets) {
                // On ne rapatrie que les premiers octets — assez pour reconnaître
                // le type — et on transporte la VRAIE taille à côté.
                //
                // Rendre null ferait passer « trop gros » pour « introuvable »,
                // et le motif d'exclusion mentirait. Or c'est le décompte des
                // motifs qui pilote toute la mise au point : un motif faux est
                // pire qu'un motif manquant.
                $extrait = $sftp->get($distant, false, 0, 4096);

                Log::info('CCC/SFTP : pièce trop volumineuse, seul un extrait est lu', [
                    'chemin_distant' => $distant,
                    'octets' => $taille,
                ]);

                return new CccDocument(
                    $extrait === false ? '' : (string) $extrait,
                    $extrait === false ? 'application/octet-stream' : $this->typeReel((string) $extrait),
                    $cheminCcc,
                    (int) $taille
                );
            }

            $contenu = $sftp->get($distant);

            if ($contenu === false || $contenu === '') {
                return null;
            }

            return new CccDocument((string) $contenu, $this->typeReel((string) $contenu), $cheminCcc);
        } catch (\Throwable $e) {
            Log::warning('CCC/SFTP : lecture en échec', [
                'chemin_distant' => $distant,
                'erreur' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Les chemins distants à essayer pour cette valeur de colonne `chem_*`.
     *
     * ⚠️ LE DÉPÔT EST PLAT. Les 24 693 pièces vivent toutes dans un seul
     * dossier : l'arborescence Windows enregistrée en base (« C:\Sites\SYDORE\ »,
     * « C:\WebDev21\TmpUpload\WEBDEV_0_5924_... ») ne correspond à RIEN sur le
     * serveur. Seul le NOM DU FICHIER compte, et tout le reste est à jeter.
     *
     * C'est heureux, car ces dossiers ne voulaient rien dire de toute façon : le
     * plus fréquent est un répertoire temporaire de téléversement au nom
     * aléatoire, effacé depuis longtemps.
     *
     * Deux candidats sont produits : le nom tel quel, puis le même avec
     * l'extension du dépôt. Le second est le cas courant — le Conseil convertit
     * tout ce qu'il reçoit.
     *
     * @return array<int, string> Vide quand la valeur ne désigne aucun fichier.
     */
    private function candidats(string $valeur): array
    {
        $valeur = str_replace('\\', '/', trim($valeur));

        // Forme composite « fichier;dossier » : les deux moitiés sont inversées
        // par rapport à un chemin ordinaire. Le dossier est de toute façon
        // inutile ici, mais le lire de travers donnerait un nom absurde.
        $nom = strpos($valeur, ';') !== false
            ? trim(explode(';', $valeur, 2)[0])
            : basename($valeur);

        $nom = trim($nom);

        // « ../ » isolé, ou valeur sans nom exploitable.
        if ($nom === '' || trim($nom, './') === '') {
            return [];
        }

        // Un nom de fichier ne contient jamais de séparateur : ce garde suffit
        // à interdire toute sortie du dossier, sans avoir à raisonner sur « .. ».
        if (strpos($nom, '/') !== false) {
            return [];
        }

        $racine = rtrim((string) $this->config['racine'], '/');
        $prefixe = $racine === '' ? '' : $racine.'/';

        $noms = [$nom];
        $converti = pathinfo($nom, PATHINFO_FILENAME).'.'.self::EXTENSION_DU_DEPOT;

        if ($converti !== $nom) {
            $noms[] = $converti;
        }

        return array_map(fn ($n) => $prefixe.$n, $noms);
    }

    /** Ouvre la session au premier appel, puis la conserve. */
    private function session(): ?SFTP
    {
        if ($this->session !== null) {
            return $this->session;
        }

        if ($this->connexionPerdue) {
            return null;
        }

        try {
            $sftp = new SFTP($this->config['hote'], (int) $this->config['port'], 30);

            if (!$sftp->login($this->config['utilisateur'], $this->config['motdepasse'])) {
                throw new \RuntimeException('authentification refusée');
            }

            return $this->session = $sftp;
        } catch (\Throwable $e) {
            // Un serveur injoignable ne doit pas produire une erreur par pièce :
            // on le note une fois, et toutes les pièces du passage sont ensuite
            // déclarées indisponibles — ce qui les fait retenter au passage
            // suivant, sans les écarter définitivement.
            $this->connexionPerdue = true;

            Log::error('CCC/SFTP : connexion impossible', [
                'hote' => $this->config['hote'],
                'port' => $this->config['port'],
                'erreur' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /** Le type réel du fichier, déduit de ses octets — jamais de son extension. */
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
