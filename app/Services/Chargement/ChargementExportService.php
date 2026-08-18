<?php

namespace App\Services\Chargement;

use App\Models\Chargement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ============================================================================
 *  LE CONTENU DU FICHIER D'EXTRACTION DES CHARGEMENTS
 * ============================================================================
 *
 * Cette classe produit les LIGNES du fichier. Elle n'écrit rien sur le disque et
 * n'envoie aucun mail : c'est le job (ExportChargementDataJob) qui expédie. La
 * séparation n'est pas cosmétique — elle permet de tester ce que contient le
 * fichier sans risquer d'envoyer quoi que ce soit.
 *
 * ----------------------------------------------------------------------------
 *  🔐 LE PÉRIMÈTRE N'EST PAS RECALCULÉ ICI
 * ----------------------------------------------------------------------------
 *
 * Il vient de ChargementListService, la MÊME classe que l'écran. C'est tout
 * l'objet de cette extraction : tant que le job avait sa propre copie, les deux
 * pouvaient diverger — et ils divergeaient.
 *
 * Le job écrivait :
 *
 *     if ($user && $user->agribusiness_id) { ...borner à sa coopérative... }
 *
 * Le cloisonnement ne s'appliquait donc QUE si le demandeur avait une
 * coopérative. Un compte DELEGATION, CONSEIL ou administrateur n'en a pas : le
 * fichier partait SANS AUCUN FILTRE, avec la totalité des chargements du pays.
 * Ce n'est pas une restriction absente, c'est une restriction qui DISPARAÎT —
 * exactement le défaut que l'export des achats a déjà connu.
 *
 * ⚠️ Le jour où l'écran a été cloisonné, l'écart est devenu franc : la
 * délégation ne voyait plus que sa région à l'écran mais recevait toujours le
 * pays par mail. Un écart entre l'écran et le fichier ne se remarque pas.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ CETTE CLASSE NE LIT PAS LA SESSION
 * ----------------------------------------------------------------------------
 *
 * Elle tourne dans un WORKER DE QUEUE, où il n'y a pas de session. Tout lui est
 * remis dans le tableau de critères, y compris l'identifiant du demandeur.
 */
class ChargementExportService
{
    /**
     * Les neuf en-têtes du fichier, dans l'ordre.
     *
     * ⚠️ « statut » est en minuscule là où les huit autres portent une majuscule.
     * CONSERVÉ TEL QUEL : des destinataires ont des tableurs, des macros ou des
     * imports calés sur ces intitulés exacts. Les corriger casserait leur travail
     * sans prévenir. Un test les fige.
     */
    public const ENTETES = [
        'Référence',
        'Magasin',
        'Quantité demandée (Kg)',
        'Quantité chargée (Kg)',
        'Produit',
        'Campagne',
        'statut',
        'Date',
        'Heure',
    ];

    /** Ce qu'on écrit quand aucun magasin n'est rattaché au chargement. */
    public const SANS_MAGASIN = 'aucun magasin';

    /**
     * Le nombre de chargements lus par aller-retour en base.
     *
     * Compromis : trop petit, on multiplie les requêtes ; trop grand, on remonte
     * le pic mémoire.
     */
    public const TAILLE_PAQUET = 500;

    /** Les critères transmis par l'écran. Voir ChargementTable::criteresExport(). */
    private array $criteres;

    public function __construct(array $criteres)
    {
        $this->criteres = $criteres;
    }

    /**
     * La requête du fichier : exactement celle de l'écran.
     *
     * 🔐 SI LE DEMANDEUR N'EXISTE PLUS, ON N'EXPORTE RIEN. Un job peut être
     * exécuté longtemps après avoir été mis en file — le compte a pu être
     * supprimé entre-temps. Sans ce garde-fou on ne planterait même pas : on
     * retomberait sur « aucun filtre », donc sur le pays entier.
     */
    public function query(): Builder
    {
        $demandeur = User::find($this->criteres['userId'] ?? null);

        if (is_null($demandeur)) {
            return Chargement::query()->whereRaw('1 = 0');
        }

        return (new ChargementListService(
            $demandeur,
            $this->criteres['search'] ?? null,
            $this->criteres['start_date'] ?? null,
            $this->criteres['end_date'] ?? null,
            (string) ($this->criteres['selectedStatus'] ?? ChargementListService::AUCUN_FILTRE),
            (string) ($this->criteres['selectedYear'] ?? ChargementListService::AUCUN_FILTRE)
        ))->query();
    }

    /**
     * Toutes les lignes du fichier.
     *
     * ⚠️ CE TABLEAU EST MONTÉ EN MÉMOIRE. C'est ce que faisait déjà le job, et
     * ce n'est pas corrigé ici : le passage en écriture au fil de l'eau
     * (StreamingXlsxWriter, comme pour les achats et les coopératives) est un
     * chantier à part, avec ses propres mesures. On garde donc la lecture par
     * PAQUETS, qui borne au moins ce que la base renvoie d'un coup.
     *
     * ⚠️ « lazy() » DÉCOUPE PAR DÉCALAGE, et le tri est « created_at DESC »
     * seul : deux chargements créés dans la même seconde peuvent permuter d'un
     * paquet à l'autre, ce qui SAUTE une ligne et en DUPLIQUE une autre. Le
     * dépôt a déjà payé ce défaut sur l'export des achats. Il est traité avec le
     * chantier d'écriture en flux, pas ici.
     */
    public function donnees(): array
    {
        $lignes = [];

        foreach ($this->query()->lazy(self::TAILLE_PAQUET) as $chargement) {
            $lignes[] = $this->ligne($chargement);
        }

        return $lignes;
    }

    /**
     * Une ligne du fichier, dans l'ordre des en-têtes.
     *
     * ⚠️ ON LIT LES RELATIONS PRÉCHARGÉES, on ne repart pas en base. Le job
     * écrivait « Storage::where('id', $row->storages[0]->id)->first() » : une
     * requête par ligne exportée, pour aller rechercher un magasin dont l'objet
     * était DÉJÀ chargé juste à côté.
     *
     * ⚠️ « Heure » vaut toujours 00:00:00. La colonne « date » de chargements est
     * de type DATE — elle ne porte pas d'heure. La colonne est conservée parce
     * qu'elle est dans les fichiers déjà diffusés ; la retirer déplacerait toutes
     * les suivantes chez les destinataires.
     */
    public function ligne(Chargement $chargement): array
    {
        $magasin = $chargement->storages->first();

        return [
            'Référence' => $chargement->reference,
            'Magasin' => $magasin ? $magasin->name : self::SANS_MAGASIN,
            'Quantité demandée (Kg)' => $chargement->quantity,
            'Quantité chargée (Kg)' => (float) $chargement->chargementItems->sum('weight'),
            'Produit' => $chargement->speculation->speculation_name ?? '',
            'Campagne' => $chargement->year->name ?? '-',
            'statut' => $chargement->status,
            'Date' => date('d-m-Y', strtotime($chargement->date)),
            'Heure' => date('H:i:s', strtotime($chargement->date)),
        ];
    }
}
