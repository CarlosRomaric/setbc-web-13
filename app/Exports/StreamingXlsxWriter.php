<?php

namespace App\Exports;

use RuntimeException;
use ZipArchive;

/**
 * ============================================================================
 *  UN CLASSEUR EXCEL ÉCRIT LIGNE PAR LIGNE, À MÉMOIRE CONSTANTE
 * ============================================================================
 *
 * ⚠️ **CETTE CLASSE EXISTE POUR UNE RAISON MESURÉE.** L'export des coopératives
 * passait par PhpSpreadsheet, qui garde CHAQUE CELLULE en mémoire sous forme
 * d'objet. Mesuré sur un worker limité à 128 Mo (config/horizon.php) :
 *
 *      1 000 coopératives ->  70 Mo
 *      5 000 coopératives -> 110 Mo
 *      7 000 coopératives -> 124 Mo
 *      8 000 coopératives -> ✗ « Allowed memory size exhausted »
 *
 * Le nombre de coopératives ne fait qu'augmenter : ce n'était pas un risque
 * théorique, c'était une date d'expiration. Trois autres pistes ont été
 * mesurées et écartées :
 *
 *   - lire la requête par paquets  -> 8 000 passe tout juste, 20 000 plante ;
 *   - le cache de cellules sur disque -> plus de 600 s, donc le timeout de 60 s ;
 *   - le format CSV via la même bibliothèque -> plante au même endroit.
 *
 * La cause est commune : **quel que soit le format de sortie, la bibliothèque
 * construit d'abord un classeur complet en mémoire.** Le plafond est là, pas
 * dans notre code.
 *
 * ----------------------------------------------------------------------------
 *  COMMENT ÇA MARCHE — UN .XLSX EST UNE ARCHIVE ZIP
 * ----------------------------------------------------------------------------
 *
 * Un fichier Excel moderne n'a rien de mystérieux : c'est un ZIP contenant des
 * fichiers XML. Renommez un .xlsx en .zip et ouvrez-le, vous les verrez.
 *
 *      [Content_Types].xml          la liste des types de contenu
 *      _rels/.rels                  « le document principal est xl/workbook.xml »
 *      xl/workbook.xml              la liste des feuilles
 *      xl/_rels/workbook.xml.rels   « la feuille 1 est ici, les styles là »
 *      xl/styles.xml                les polices (dont le GRAS de l'en-tête)
 *      xl/worksheets/sheet1.xml     les lignes et les cellules
 *
 * Seul le dernier grossit avec les données. On l'écrit donc **au fil de l'eau
 * dans un fichier temporaire** : une ligne lue, une ligne écrite, rien
 * d'accumulé. À la fermeture, on assemble le ZIP — et ZipArchive lit ce fichier
 * depuis le disque, sans le charger en mémoire.
 *
 * Résultat mesuré : **empreinte constante quel que soit le nombre de lignes.**
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ DEUX CHOIX D'ÉCRITURE QUI RENDENT LE FLUX POSSIBLE
 * ----------------------------------------------------------------------------
 *
 * 1. **Chaînes « en ligne » (inlineStr).** Excel sait aussi stocker les textes
 *    dans une table partagée (xl/sharedStrings.xml) pour ne pas répéter deux
 *    fois le même mot. C'est plus compact — mais il faudrait garder cette table
 *    entière en mémoire jusqu'à la fin, ce qui ramènerait exactement le problème
 *    qu'on élimine. On écrit donc le texte dans la cellule elle-même.
 *
 * 2. **Tout est du texte.** Aucune cellule n'est déclarée numérique. Ce n'est
 *    pas un raccourci : les montants sont déjà mis en forme par format_amount(),
 *    qui sépare les milliers par une espace (« 1 500 »). C'est ce que les
 *    utilisateurs reçoivent aujourd'hui, et le changer modifierait le contenu de
 *    leurs fichiers.
 *
 *    ⚠️ EXCEPTION SUR DEMANDE : ecrireLigne() accepte la liste des colonnes à
 *    écrire en NOMBRE. C'est un choix de l'appelant, colonne par colonne, et
 *    jamais un comportement par défaut : les exports existants ne changent pas.
 *    Il sert quand le destinataire doit CALCULER sur la colonne (une SOMME des
 *    poids d'un chargement) — sur du texte, Excel répond 0.
 */
class StreamingXlsxWriter
{
    /** L'index du style « gras » dans styles.xml (voir styleSheetXml()). */
    private const STYLE_GRAS = 1;

    /** Le nom de l'onglet. */
    private $nomFeuille;

    /** Le fichier temporaire qui reçoit les lignes au fil de l'eau. */
    private $cheminFeuille;

    /** @var resource|null */
    private $feuille;

    /** Le numéro de la prochaine ligne (Excel compte à partir de 1). */
    private $ligneCourante = 0;

    private $ferme = false;

    public function __construct(string $nomFeuille = 'Feuille1')
    {
        if (! class_exists(ZipArchive::class)) {
            // Message explicite : sans cette extension, l'écriture échouerait plus
            // loin avec une erreur incompréhensible. PhpSpreadsheet en dépendait
            // déjà — la production l'a forcément.
            throw new RuntimeException(
                "L'extension PHP « zip » est requise pour écrire un fichier Excel."
            );
        }

        $this->nomFeuille = $nomFeuille;
        $this->cheminFeuille = tempnam(sys_get_temp_dir(), 'xlsx');

        $this->feuille = fopen($this->cheminFeuille, 'w');

        fwrite($this->feuille, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>');
        fwrite(
            $this->feuille,
            '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
        );
    }

    /** La ligne d'en-tête, en gras. */
    public function ecrireEntetes(array $valeurs): void
    {
        $this->ecrireLigne($valeurs, self::STYLE_GRAS);
    }

    /**
     * Une ligne de données.
     *
     * @param array    $valeurs   Les cellules, dans l'ordre des colonnes.
     * @param int|null $style     L'index d'un style de styles.xml, ou null.
     * @param int[]    $numeriques Les positions (à partir de 0) des colonnes à
     *                             écrire en NOMBRE. Une valeur qui n'est pas un
     *                             nombre y reste du texte : mieux vaut une
     *                             cellule lisible qu'un fichier qu'Excel déclare
     *                             corrompu.
     */
    public function ecrireLigne(array $valeurs, ?int $style = null, array $numeriques = []): void
    {
        $this->ligneCourante++;

        fwrite($this->feuille, '<row r="' . $this->ligneCourante . '">');

        $colonne = 0;
        foreach ($valeurs as $valeur) {
            $colonne++;

            $reference = $this->lettreColonne($colonne) . $this->ligneCourante;
            $attributStyle = $style !== null ? ' s="' . $style . '"' : '';

            // ⚠️ is_numeric, et pas un simple transtypage : « 60.00 » (une
            // colonne décimale lue en base) est un nombre, mais « 1 500 » ou
            // « » ne le sont pas. Les écrire tels quels dans un <v> produirait
            // un fichier qu'Excel refuse d'ouvrir.
            if (in_array($colonne - 1, $numeriques, true) && is_numeric($valeur)) {
                fwrite(
                    $this->feuille,
                    '<c r="' . $reference . '"' . $attributStyle . ' t="n"><v>' . ($valeur + 0) . '</v></c>'
                );

                continue;
            }

            fwrite(
                $this->feuille,
                '<c r="' . $reference . '"' . $attributStyle . ' t="inlineStr"><is><t xml:space="preserve">'
                    . $this->echapper($valeur)
                    . '</t></is></c>'
            );
        }

        fwrite($this->feuille, '</row>');
    }

    /**
     * Termine la feuille et assemble l'archive à l'emplacement demandé.
     *
     * ⚠️ « addFile » fait lire le fichier temporaire PAR ZipArchive, depuis le
     * disque. Utiliser « addFromString(file_get_contents(...)) » à la place
     * chargerait toute la feuille en mémoire d'un coup et annulerait tout
     * l'intérêt de cette classe.
     */
    public function fermer(string $cheminDestination): void
    {
        if ($this->ferme) {
            throw new RuntimeException('Ce classeur a déjà été fermé.');
        }

        fwrite($this->feuille, '</sheetData></worksheet>');
        fclose($this->feuille);
        $this->ferme = true;

        $zip = new ZipArchive();

        if ($zip->open($cheminDestination, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($this->cheminFeuille);

            throw new RuntimeException("Impossible d'écrire le fichier « {$cheminDestination} ».");
        }

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->relsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->styleSheetXml());
        $zip->addFile($this->cheminFeuille, 'xl/worksheets/sheet1.xml');

        $zip->close();

        @unlink($this->cheminFeuille);
    }

    /** Ménage si personne n'a appelé fermer() — une exception en cours de route. */
    public function __destruct()
    {
        if (! $this->ferme) {
            if (is_resource($this->feuille)) {
                fclose($this->feuille);
            }

            @unlink($this->cheminFeuille);
        }
    }

    // ------------------------------------------------------------------------
    // LES MORCEAUX DE XML
    // ------------------------------------------------------------------------

    /**
     * La référence de colonne d'Excel : 1 -> A, 26 -> Z, 27 -> AA…
     *
     * ⚠️ Ce n'est PAS une simple base 26 : il n'y a pas de « chiffre zéro » dans
     * ce système (après Z vient AA, pas BA). D'où le « -1 » avant chaque division.
     */
    private function lettreColonne(int $numero): string
    {
        $lettres = '';

        while ($numero > 0) {
            $numero--;
            $lettres = chr(65 + ($numero % 26)) . $lettres;
            $numero = intdiv($numero, 26);
        }

        return $lettres;
    }

    /**
     * Le texte d'une cellule, rendu inoffensif pour le XML.
     *
     * ⚠️ DEUX PROTECTIONS, ET AUCUNE N'EST FACULTATIVE :
     *
     * 1. Les caractères « & », « < » et « > » doivent être échappés, sinon un nom
     *    de coopérative contenant « & » — ce qui arrive — produit un XML invalide
     *    et Excel refuse d'ouvrir le fichier ENTIER, pas seulement cette cellule.
     *
     * 2. Les caractères de contrôle sont retirés. Ils sont INTERDITS en XML 1.0,
     *    même échappés ; une donnée mal saisie en base suffirait à rendre le
     *    fichier illisible. On préfère perdre un caractère invisible que le
     *    fichier.
     */
    private function echapper($valeur): string
    {
        $texte = (string) $valeur;

        $texte = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $texte);

        return htmlspecialchars($texte, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }

    private function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private function relsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private function workbookXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"'
            . ' xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . $this->echapper($this->nomFeuille) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    private function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    /**
     * Les styles. Deux polices : la normale, et la GRASSE de l'en-tête.
     *
     * ⚠️ Les blocs « fills » et « borders » paraissent inutiles puisqu'on ne s'en
     * sert pas. Ils ne le sont pas : Excel EXIGE leur présence, et attend même que
     * le second remplissage soit « gray125 ». Les retirer donne un fichier
     * qu'Excel déclare corrompu — sans expliquer pourquoi.
     */
    private function styleSheetXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="11"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="2">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '</fills>'
            . '<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            // Index 0 = normal, index 1 = gras (self::STYLE_GRAS).
            . '<cellXfs count="2">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1"/>'
            . '</cellXfs>'
            . '</styleSheet>';
    }
}
