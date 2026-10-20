<?php

namespace App\Services\Ccc;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  RANGER UN DOCUMENT DU CONSEIL COMME LE FORMULAIRE L'AURAIT RANGÉ
 * ============================================================================
 *
 * Cette classe fait trois choses : elle CONTRÔLE le document, elle l'ÉCRIT sur
 * le disque public, et elle sait TOUT DÉFAIRE.
 *
 * ----------------------------------------------------------------------------
 *  LES MÊMES RÈGLES QUE LE FORMULAIRE, PAS DES RÈGLES VOISINES
 * ----------------------------------------------------------------------------
 *
 * Les contrôles ci-dessous ne sont pas inventés : ils recopient exactement ceux
 * de SignupStepOneRequest et SignupStepTwoRequest.
 *
 *      registre de commerce, DFE  ->  mimes:pdf,png,jpeg,jpg | max:2048
 *      pièces d'identité, portrait ->  image                 | max:2048
 *
 * Le principe est simple : ce qu'un humain ne peut pas déposer, l'automate ne
 * doit pas pouvoir le déposer non plus. Sinon on fabrique des demandes qui
 * n'auraient jamais pu exister, et le back-office se retrouve à arbitrer des cas
 * que personne n'a prévus.
 *
 * Noter au passage qu'un PDF est REFUSÉ comme pièce d'identité : la règle du
 * formulaire est `image`, pas `mimes:pdf,...`. C'est une différence facile à
 * manquer entre les deux familles de champs.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI SAVOIR DÉFAIRE
 * ----------------------------------------------------------------------------
 *
 * Le disque n'est pas transactionnel. Une demande écrit huit fichiers puis
 * échoue à la neuvième ligne : sans rattrapage, ces huit fichiers restent là
 * pour toujours, sans que rien ne les référence. Le parcours humain souffre
 * déjà de ce défaut (une étape 1 abandonnée laisse ses fichiers derrière elle) ;
 * ce n'est pas une raison pour en ajouter.
 */
class CccDocumentStore
{
    /** Règle de type : un justificatif, où le PDF est admis. */
    public const REGLE_JUSTIFICATIF = 'justificatif';

    /** Règle de type : une image seulement (pièces d'identité, portrait). */
    public const REGLE_IMAGE = 'image';

    /** @var CccDocumentFetcher */
    private $fetcher;

    /** @var float Taille maximale admise, en kilooctets. */
    private $tailleMaxKo;

    /**
     * Les chemins écrits depuis la dernière remise à zéro.
     *
     * @var array<int, string>
     */
    private $ecrits = [];

    public function __construct(CccDocumentFetcher $fetcher, float $tailleMaxKo)
    {
        $this->fetcher = $fetcher;
        $this->tailleMaxKo = $tailleMaxKo;
    }

    /** Repart d'une ardoise vierge, au début du traitement d'une coopérative. */
    public function oublierLesEcritures(): void
    {
        $this->ecrits = [];
    }

    /** @return array<int, string> Les chemins écrits depuis la dernière remise à zéro. */
    public function ecrits(): array
    {
        return $this->ecrits;
    }

    /**
     * Supprime tout ce qui a été écrit depuis la dernière remise à zéro.
     *
     * Appelée quand le traitement d'une coopérative échoue après avoir déjà
     * rangé des fichiers.
     */
    public function toutDefaire(): void
    {
        foreach ($this->ecrits as $chemin) {
            try {
                Storage::disk('public')->delete($chemin);
            } catch (\Throwable $e) {
                // Un ménage raté ne doit jamais masquer l'erreur d'origine : on
                // se contente de laisser une trace pour qu'un humain puisse
                // balayer plus tard.
                Log::warning('CCC : fichier orphelin non supprimé', [
                    'chemin' => $chemin,
                    'erreur' => $e->getMessage(),
                ]);
            }
        }

        $this->oublierLesEcritures();
    }

    /**
     * Récupère un document et le range, ou explique pourquoi c'est impossible.
     *
     * @param string $dossier Dossier du disque public, ex. « dfe ».
     * @param string $regle   self::REGLE_JUSTIFICATIF ou self::REGLE_IMAGE.
     *
     * @return string Le chemin relatif rangé, ex. « dfe/9f3a....pdf ».
     * @throws CccIneligibleException si le document est absent, du mauvais type
     *                               ou trop volumineux.
     */
    public function rangerObligatoire(?string $cheminCcc, string $dossier, string $regle, string $champ): string
    {
        $document = $this->recupererControle($cheminCcc, $regle, $champ);

        $this->controlerTaille($document->tailleKo(), $champ);

        return $this->ecrire($dossier, $document->contenu(), $document->extension());
    }

    /**
     * Range un justificatif que le Conseil a photographié en plusieurs pages.
     *
     * Le Conseil scanne le DFE en trois images (chem_dfe, chem_dfe1, chem_dfe2)
     * et le registre de commerce en deux (chem_rc, chem_rc2) ; le formulaire,
     * lui, n'a qu'un seul champ par pièce. N'envoyer que la première page, c'est
     * envoyer une pièce incomplète : Push a refusé 96 demandes pour cette raison
     * (constaté le 2026-10-20). Les pages sont donc réunies dans un seul PDF,
     * une page par image, dans l'ordre des colonnes.
     *
     * Une seule page renseignée : elle est rangée telle quelle, comme avant.
     *
     * Une page enregistrée mais introuvable fait échouer toute la pièce : un DFE
     * à qui il manque une page sera refusé par Push de la même façon.
     *
     * @param array<int, string|null> $cheminsCcc Les pages, dans l'ordre.
     *
     * @return string Le chemin relatif rangé, ex. « dfe/9f3a....pdf ».
     * @throws CccIneligibleException
     */
    public function rangerJustificatifMultiPages(array $cheminsCcc, string $dossier, string $champ): string
    {
        $chemins = array_values(array_filter($cheminsCcc, function ($chemin) {
            return !$this->cheminVide($chemin);
        }));

        // Une même image saisie dans deux colonnes ne fait pas deux pages.
        $chemins = array_values(array_unique(array_map('trim', $chemins)));

        if (count($chemins) <= 1) {
            return $this->rangerObligatoire($chemins[0] ?? null, $dossier, self::REGLE_JUSTIFICATIF, $champ);
        }

        $pages = [];
        foreach ($chemins as $chemin) {
            $pages[] = $this->recupererControle($chemin, self::REGLE_JUSTIFICATIF, $champ);
        }

        foreach ($pages as $page) {
            // On ne sait pas assembler un PDF avec d'autres pages. Cela n'existe
            // pratiquement pas chez le Conseil (un seul RC en PDF dans SICOPS au
            // 2026-10-20) : on écarte plutôt que d'envoyer une pièce tronquée.
            if (!$page->estUneImage()) {
                throw new CccIneligibleException("document_non_assemblable:{$champ}");
            }
        }

        $pdf = $this->assemblerEnPdf($pages);

        // Même plafond que le formulaire, et toujours pas de recompression.
        $this->controlerTaille(strlen($pdf) / 1024, $champ);

        return $this->ecrire($dossier, $pdf, 'pdf');
    }

    /**
     * Récupère un document et vérifie son type, sans encore l'écrire.
     *
     * @throws CccIneligibleException
     */
    private function recupererControle(?string $cheminCcc, string $regle, string $champ): CccDocument
    {
        // Trois motifs distincts pour trois situations que la mise au point doit
        // pouvoir séparer — constaté en production le 2026-10-05, où un SFTP
        // injoignable s'est fait passer pendant un mois pour « 56 pièces
        // introuvables » :
        //
        //   - document_absent        : le Conseil n'a rien enregistré (ou un
        //                              bouchon comme « ##### ») — à lui de compléter ;
        //   - documents_indisponibles: le dépôt ne répond pas — on retente à
        //                              l'heure suivante, rien à demander à personne ;
        //   - document_introuvable   : le dépôt répond mais n'a pas ce fichier.
        if ($this->cheminVide($cheminCcc)) {
            throw new CccIneligibleException("document_absent:{$champ}");
        }

        $document = $this->fetcher->recuperer($cheminCcc);

        if ($document === null) {
            throw new CccIneligibleException(
                $this->fetcher->estDisponible()
                    ? "document_introuvable:{$champ}"
                    : "documents_indisponibles:{$champ}"
            );
        }

        if ($document->extension() === null) {
            throw new CccIneligibleException("document_type_invalide:{$champ}");
        }

        // Le formulaire exige une IMAGE pour les pièces d'identité : un PDF, même
        // parfaitement lisible, y est refusé.
        if ($regle === self::REGLE_IMAGE && !$document->estUneImage()) {
            throw new CccIneligibleException("document_type_invalide:{$champ}");
        }

        return $document;
    }

    /** @throws CccIneligibleException */
    private function controlerTaille(float $tailleKo, string $champ): void
    {
        if ($tailleKo > $this->tailleMaxKo) {
            // On ne recompresse pas. Une pièce d'identité silencieusement
            // dégradée pour tenir sous une limite, c'est un problème de
            // conformité, pas un service rendu.
            throw new CccIneligibleException("document_trop_volumineux:{$champ}");
        }
    }

    private function ecrire(string $dossier, string $contenu, string $extension): string
    {
        // Str::random(40) reproduit la forme des noms que produit hashName() sur
        // le parcours humain : sur le disque, rien ne distingue une demande
        // automatique d'une demande saisie à la main.
        $chemin = $dossier.'/'.Str::random(40).'.'.$extension;

        Storage::disk('public')->put($chemin, $contenu);

        $this->ecrits[] = $chemin;

        return $chemin;
    }

    /**
     * Une page A4 par image, l'image agrandie ou réduite pour occuper la page
     * sans être déformée. Les octets de l'image sont repris tels quels.
     *
     * @param array<int, CccDocument> $pages
     */
    private function assemblerEnPdf(array $pages): string
    {
        // A4 en points, moins une marge de 20 pt de chaque côté.
        $largeurUtile = 595.28 - 40;
        $hauteurUtile = 841.89 - 40;

        $html = '<html><head><style>'
            .'@page { margin: 20pt; } body { margin: 0; }'
            .'.page { text-align: center; page-break-after: always; }'
            .'.page:last-child { page-break-after: auto; }'
            .'</style></head><body>';

        foreach ($pages as $page) {
            $dimensions = @getimagesizefromstring($page->contenu());
            [$largeur, $hauteur] = $dimensions ? [$dimensions[0], $dimensions[1]] : [1, 1];

            $echelle = min($largeurUtile / max(1, $largeur), $hauteurUtile / max(1, $hauteur));

            $html .= sprintf(
                '<div class="page"><img src="data:%s;base64,%s" style="width:%.2fpt;height:%.2fpt;"></div>',
                $page->mime(),
                base64_encode($page->contenu()),
                $largeur * $echelle,
                // Une hauteur pile égale à la page fait déborder dompdf sur une
                // page blanche : on retire un point.
                $hauteur * $echelle - 1
            );
        }

        $html .= '</body></html>';

        // logOutputFile vide : sinon dompdf écrit /tmp/log.htm, et le premier
        // utilisateur système qui le crée empêche tous les autres de rendre un
        // PDF (constaté en production le 2026-10-20 : tâche planifiée en échec
        // après un essai lancé à la main sous un autre compte).
        $dompdf = new \Dompdf\Dompdf(['isRemoteEnabled' => false, 'logOutputFile' => '']);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->loadHtml($html);
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /**
     * Un chemin qui ne désigne aucun fichier.
     *
     * Le Conseil remplit parfois la colonne avec un bouchon (« ##### ») plutôt
     * que de la laisser vide. Sans ce garde, on irait demander « ##### » au dépôt
     * et on compterait une pièce « introuvable » là où il n'y a rien à trouver.
     */
    private function cheminVide(?string $cheminCcc): bool
    {
        return preg_match('/[A-Za-z0-9]/', (string) $cheminCcc) !== 1;
    }

    /**
     * Comme rangerObligatoire(), mais rend la chaîne vide au lieu d'échouer.
     *
     * Réservé aux champs que le formulaire lui-même laisse facultatifs : le
     * verso d'une pièce d'identité (une carte peut n'avoir qu'un recto
     * exploitable). Le contrôleur y met déjà '' plutôt que null.
     */
    public function rangerFacultatif(?string $cheminCcc, string $dossier, string $regle, string $champ): string
    {
        try {
            return $this->rangerObligatoire($cheminCcc, $dossier, $regle, $champ);
        } catch (CccIneligibleException $e) {
            return '';
        }
    }
}
