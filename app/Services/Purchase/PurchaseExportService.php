<?php

namespace App\Services\Purchase;

use App\Exports\StreamingXlsxWriter;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ============================================================================
 *  L'EXTRACTION EXCEL DE L'HISTORIQUE DES ACHATS
 * ============================================================================
 *
 * Deux responsabilités, et deux seulement : **quelles lignes** partent dans le
 * fichier, et **quelles valeurs** chaque ligne porte. L'envoi du mail et la
 * gestion du fichier temporaire restent au job.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE PÉRIMÈTRE VIENT DES CRITÈRES, JAMAIS DE LA SESSION
 * ----------------------------------------------------------------------------
 *
 * L'ancienne version calculait son périmètre en lisant « session()->get(…) ».
 * Or ce code s'exécute dans un WORKER DE QUEUE, où il n'y a pas de session : la
 * valeur y était toujours nulle. Pire, la liste d'identifiants qui en découlait
 * ressortait vide, et le filtre était alors purement ABANDONNÉ :
 *
 *     if (empty($values)) { return $query; }   // plus aucune restriction
 *
 * Une restriction qui disparaît quand elle échoue est le pire des deux mondes :
 * le fichier envoyé contenait PLUS de lignes que son destinataire n'en voit à
 * l'écran, sans erreur et sans trace. Le cloisonnement est désormais celui de
 * PurchaseListService — c'est-à-dire, littéralement, celui de l'écran.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ ET L'ÉCRITURE NE MONTE PLUS LE CLASSEUR EN MÉMOIRE
 * ----------------------------------------------------------------------------
 *
 * L'ancienne version construisait un objet Spreadsheet complet, cellule par
 * cellule, avant de l'enregistrer. Le découpage par paquets qui l'accompagnait
 * limitait les MODÈLES chargés, pas les CELLULES : la mémoire continuait donc de
 * croître avec le nombre de lignes, jusqu'à tuer le worker (128 Mo).
 *
 * Mesuré sur l'export des coopératives, à sept colonnes : plantage vers 7 500
 * lignes. Ce fichier-ci en compte SEIZE, donc son plafond était plus bas encore.
 * StreamingXlsxWriter écrit au fil de l'eau, avec une empreinte constante de
 * quelques mégaoctets quel que soit le volume.
 */
class PurchaseExportService
{
    /**
     * Les seize en-têtes du fichier, dans l'ordre.
     *
     * ⚠️ Deux libellés portent une faute — « Reférence » et « Date d'echeance ».
     * Elles sont CONSERVÉES : des destinataires ont des tableurs, des macros ou
     * des imports calés sur ces intitulés exacts. Les corriger casserait leur
     * travail sans prévenir. PurchaseExportContentTest les fige.
     */
    public const ENTETES = [
        'Reférence',
        'Date',
        'Heure',
        'Quantité achetée (Kg)',
        'Spéculation',
        "Mode d'achat",
        "Type d'achat",
        'Statut',
        'Montant (FCFA)',
        'Montant réglé sur carte',
        'Montant réglé en Espèce (FCFA)',
        'Producteur',
        'Numéro de Téléphone Producteur',
        'Délégué',
        'Numéro de Téléphone Délégué',
        "Date d'echeance",
    ];

    /**
     * Le nombre d'achats lus par aller-retour en base.
     *
     * Compromis : trop petit, on multiplie les requêtes ; trop grand, on remonte
     * le pic mémoire qu'on cherche justement à supprimer.
     */
    private const TAILLE_PAQUET = 500;

    /** Les critères transmis par l'écran. Voir PurchaseTable::exportSelected(). */
    private array $criteres;

    public function __construct(array $criteres)
    {
        $this->criteres = $criteres;
    }

    // ------------------------------------------------------------------------
    // LES LIGNES
    // ------------------------------------------------------------------------

    /**
     * La requête du fichier : celle de l'écran, plus les bornes de période.
     *
     * ⚠️ SI L'UTILISATEUR N'EXISTE PLUS, ON N'EXPORTE RIEN. Un job peut être
     * exécuté longtemps après avoir été mis en file — le compte a pu être
     * supprimé entre-temps. Sans ce garde-fou, on planterait ; et surtout, on ne
     * doit jamais retomber sur un périmètre « par défaut » qui serait plus large.
     */
    public function query(): Builder
    {
        $user = User::find($this->criteres['userId'] ?? null);

        if (is_null($user)) {
            return Purchase::query()->whereRaw('1 = 0');
        }

        $service = new PurchaseListService(
            $user,
            $this->criteres['agribusiness_id'] ?? null,
            $this->criteres['speculation_id'] ?? null
        );

        $query = $service->query([
            'search' => $this->criteres['search'] ?? null,
            'purchase_type' => $this->criteres['purchase_type'] ?? 'TOUT',
            'advanced_filters' => $this->criteres['advanced_filters'] ?? [],
            'start_date' => $this->criteres['start_date'] ?? null,
            'end_date' => $this->criteres['end_date'] ?? null,
        ]);

        return $this->restreindreAuxCampagnes($query);
    }

    /**
     * Restriction supplémentaire par campagne, quand l'appelant en impose une.
     *
     * ⚠️ ELLE EXISTE POUR UN SECOND APPELANT, ET NON POUR L'HISTORIQUE DES ACHATS.
     *
     * Purchase\PurchaseUserTable — un autre écran, non refactorisé à ce jour —
     * partage ce job et lui transmet une clé « year_id » qu'il a calculée
     * lui-même. L'ancien service l'appliquait ; la retirer changerait donc son
     * fichier à lui, sans que personne ne l'ait demandé.
     *
     * PurchaseTable, lui, n'envoie pas cette clé : ses campagnes sont déduites de
     * la spéculation, exactement comme à l'écran.
     */
    private function restreindreAuxCampagnes(Builder $query): Builder
    {
        $campagnes = $this->criteres['year_id'] ?? null;

        if (is_array($campagnes)) {
            return $query->whereIn('purchases.year_id', $campagnes);
        }

        if (! is_null($campagnes)) {
            return $query->where('purchases.year_id', $campagnes);
        }

        return $query;
    }

    /**
     * ============================================================================
     *  COMBIEN DE LIGNES CETTE EXTRACTION PRODUIRAIT-ELLE ?
     * ============================================================================
     *
     * Appelée AVANT de mettre le job en file, pour refuser tout de suite une
     * demande hors de portée — et l'expliquer — au lieu de laisser l'utilisateur
     * attendre un mail qui n'arriverait jamais.
     *
     * ⚠️ « reorder() » N'EST PAS UNE COQUETTERIE : IL ÉVITE UNE ERREUR SQL SERVER.
     *
     * La requête se termine par « ORDER BY created_at DESC, id ». Or « count() »
     * de Laravel, contrairement à « paginate() », NE RETIRE PAS les tris avant de
     * poser son agrégat. SQL Server refuse alors la requête :
     *
     *     Column 'purchases.created_at' is invalid in the ORDER BY clause because
     *     it is not contained in either an aggregate function or the GROUP BY
     *
     * MySQL, lui, l'accepte sans broncher. Le défaut serait donc INVISIBLE en
     * développement et systématique en production — le pire des profils. On retire
     * le tri explicitement ; compter n'en a de toute façon aucun besoin.
     */
    public function nombreDeLignes(): int
    {
        return $this->query()->reorder()->count();
    }

    /**
     * Une ligne du fichier, dans l'ordre des en-têtes.
     *
     * ⚠️ LE MONTANT TOTAL EST CELUI DES SACS, PAS CELUI DE L'ÉCRAN.
     *
     * L'écran affiche Purchase::displayTotalAmount(), qui privilégie le total
     * transmis par le mobile (total_amount_purchase) et ne retombe sur la somme
     * des sacs qu'à défaut. Le fichier, lui, a TOUJOURS additionné les sacs. Pour
     * un achat qui porte les deux, les deux chiffres peuvent donc différer.
     *
     * Cet écart est conservé tel quel : il touche à des MONTANTS, et l'aligner
     * changerait les chiffres de fichiers déjà diffusés et rapprochés. C'est une
     * décision métier, pas un choix technique — elle est remontée à part.
     */
    public function ligne(Purchase $achat): array
    {
        $sacs = $achat->purchaseItems;
        $depotVente = $achat->depotventes->first();

        $montantTotal = $sacs->sum('amount');

        return [
            $achat->reference,
            date('d/m/Y', strtotime($achat->created_at)),
            date('H:i:s', strtotime($achat->created_at)),
            $sacs->sum('weight'),
            optional(optional($achat->year)->speculation)->speculation_name,
            $achat->origin === 'ONLINE' ? 'EN LIGNE' : 'HORS LIGNE',
            $depotVente ? 'DEPOT VENTE' : 'VENTE DIRECTE',
            $this->statut($achat, $depotVente),
            $this->montant($montantTotal),
            $this->montant($achat->amount_push),
            /**
             * ⚠️ UN DÉPÔT-VENTE NON RÉGLÉ (status = 0) N'A REÇU AUCUNE ESPÈCE.
             *
             * Règle discrète, tenant en un ternaire, et invisible à la lecture :
             * sans elle, le fichier annoncerait des espèces jamais versées.
             */
            $depotVente && (int) $depotVente->status === 0
                ? 0
                : $this->montant($montantTotal - $achat->amount_push),
            // ⚠️ L'espace finale est d'origine et se voit dans la cellule. Des
            // traitements en aval peuvent en dépendre : on la conserve.
            $achat->farmer ? $achat->farmer->lastname . ' ' . $achat->farmer->firstname . ' ' : '',
            $achat->farmer ? $achat->farmer->phone : '',
            $achat->user ? $achat->user->lastname . ' ' . $achat->user->firstname : '',
            $achat->user ? $achat->user->phone : '',
            optional($depotVente)->due_date ?? '',
        ];
    }

    /**
     * L'état du paiement, tel que le fichier le nomme.
     *
     * ⚠️ « PAIEMENT NON EFFECTUÉ » désigne ici un DÉPÔT-VENTE en attente, et non
     * un achat impayé. Les libellés de ce fichier ne recouvrent pas exactement
     * ceux du sélecteur de l'écran : c'est déroutant, c'est l'existant.
     */
    private function statut(Purchase $achat, $depotVente): string
    {
        if ($achat->status === 'PAYE') {
            return 'PAIEMENT EFFECTUÉ';
        }

        return $depotVente ? 'PAIEMENT NON EFFECTUÉ' : 'PAIEMENT EN ATTENTE';
    }

    /** Le format monétaire du fichier : séparateur d'espace, aucune décimale. */
    private function montant($valeur): string
    {
        return number_format((float) $valeur, 0, '.', ' ');
    }

    // ------------------------------------------------------------------------
    // L'ÉCRITURE
    // ------------------------------------------------------------------------

    /**
     * Écrit le classeur et rend le nombre de lignes de données.
     *
     * ⚠️ « lazy() » NE CHARGE JAMAIS PLUS D'UN PAQUET EN MÉMOIRE — c'est la moitié
     * du gain. L'autre moitié est dans StreamingXlsxWriter, qui n'accumule pas les
     * cellules. Remplacer l'un des deux par un « get() » ou un classeur monté en
     * mémoire ramènerait le plafond.
     *
     * ⚠️ La pagination de « lazy() » se fait par DÉCALAGE : elle EXIGE un ordre
     * de tri unique, faute de quoi des lignes sont sautées ou dupliquées. Le
     * départage par identifiant est posé dans PurchaseListService — ne pas le
     * retirer en croyant simplifier.
     */
    public function ecrireClasseur(string $cheminDestination): int
    {
        $classeur = new StreamingXlsxWriter('Achats');
        $classeur->ecrireEntetes(self::ENTETES);

        $ecrites = 0;

        foreach ($this->query()->lazy(self::TAILLE_PAQUET) as $achat) {
            $classeur->ecrireLigne($this->ligne($achat));
            $ecrites++;
        }

        $classeur->fermer($cheminDestination);

        return $ecrites;
    }
}
