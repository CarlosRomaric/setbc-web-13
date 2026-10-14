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

        $extension = $document->extension();

        if ($extension === null) {
            throw new CccIneligibleException("document_type_invalide:{$champ}");
        }

        // Le formulaire exige une IMAGE pour les pièces d'identité : un PDF, même
        // parfaitement lisible, y est refusé.
        if ($regle === self::REGLE_IMAGE && !$document->estUneImage()) {
            throw new CccIneligibleException("document_type_invalide:{$champ}");
        }

        if ($document->tailleKo() > $this->tailleMaxKo) {
            // On ne recompresse pas. Une pièce d'identité silencieusement
            // dégradée pour tenir sous une limite, c'est un problème de
            // conformité, pas un service rendu.
            throw new CccIneligibleException("document_trop_volumineux:{$champ}");
        }

        // Str::random(40) reproduit la forme des noms que produit hashName() sur
        // le parcours humain : sur le disque, rien ne distingue une demande
        // automatique d'une demande saisie à la main.
        $chemin = $dossier.'/'.Str::random(40).'.'.$extension;

        Storage::disk('public')->put($chemin, $document->contenu());

        $this->ecrits[] = $chemin;

        return $chemin;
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
