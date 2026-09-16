<?php

namespace App\Services\Farmer;

use App\Exports\StreamingXlsxWriter;
use App\Models\User;
use App\Support\CampagnePeriode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * ============================================================================
 *  L'EXTRACTION EXCEL DES PRODUCTEURS
 * ============================================================================
 *
 * ⚠️ **ELLE PART DE LA MÊME REQUÊTE QUE L'ÉCRAN** (FarmerListService), avec les
 * mêmes filtres et le même cloisonnement. C'est la seule façon d'assurer qu'un
 * fichier contient EXACTEMENT ce que l'utilisateur avait sous les yeux.
 *
 * ----------------------------------------------------------------------------
 *  🐞 CE QUI CLOCHAIT, ET QUI JUSTIFIE CETTE CLASSE
 * ----------------------------------------------------------------------------
 *
 * L'export vivait dans ExportFarmerDataJob, avec sa propre requête écrite à la
 * main. Quatre défauts empilés :
 *
 *  1. **La période était perdue en route.** La fenêtre d'export appelait
 *     `ExportFarmerDataJob::dispatch($userId, $email, $nom, $debut, $fin)` quand
 *     le job attendait `($userId, $email, $filenamePrefix, $batchSize)` : la date
 *     de début finissait dans la taille des lots — `chunk('2025-10-01')`, lu
 *     comme 2025 — et la date de fin était jetée en silence, PHP acceptant les
 *     arguments surnuméraires. **Le fichier contenait tous les producteurs du
 *     périmètre, quelles que soient les dates saisies.**
 *
 *  2. **Le cloisonnement n'était pas celui de l'écran.** Notamment, un profil
 *     CONSEIL sans coopérative rattachée y provoquait un « property id on null ».
 *
 *  3. **Cinq requêtes PAR PRODUCTEUR** : getQuotaFarmers(), totalAmountQuery()
 *     appelée deux fois, totalPushAmountQuery(), plus les relations. L'export
 *     n'est pas paginé — sur le périmètre national, il ne se terminait pas.
 *
 *  4. **Un courriel PAR LOT de 1 000 lignes.** Un export de 25 000 producteurs
 *     envoyait vingt-cinq messages, chacun avec un fichier partiel.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI LE CLASSEUR EST ÉCRIT EN FLUX
 * ----------------------------------------------------------------------------
 *
 * Le Conseil demande l'extraction d'une CAMPAGNE ENTIÈRE — de l'ordre de 25 000
 * producteurs actifs, mesurés en production. Accumuler les lignes en mémoire
 * puis fabriquer le classeur d'un coup, comme le faisait l'ancien code, mourait
 * bien avant sur un worker limité à 128 Mo (mesuré à ~7 500 lignes pour
 * l'export des coopératives, qui a été repris pour cette raison).
 *
 * Ici : un producteur lu, une ligne écrite sur le disque. L'empreinte mémoire ne
 * dépend plus du nombre de lignes. C'est ce qui permet de NE PAS imposer la
 * limitation d'une semaine que la fenêtre d'export suggérait pour contourner le
 * problème.
 *
 * ⚠️ « lazy() » plutôt que « cursor() » : les lignes défilent par paquets, ce qui
 * laisse la connexion libre entre deux paquets. Sur SQL Server, lancer une
 * requête pendant qu'un curseur est ouvert sur la même connexion est un échec
 * classique du pilote, pas un simple ralentissement.
 */
class FarmerExportService
{
    /**
     * La taille des paquets de lecture.
     *
     * ⚠️ C'est un curseur entre mémoire et nombre d'allers-retours, pas un
     * réglage à maximiser. 500 lignes, c'est une cinquantaine de requêtes pour
     * 25 000 producteurs — et une empreinte qui ne dépend plus du total.
     */
    private const TAILLE_PAQUET = 500;

    private FarmerListService $liste;

    private array $criteres;

    private ?CampagnePeriode $periode;

    /**
     * @param User             $user     L'utilisateur pour qui le fichier est produit.
     * @param CampagnePeriode|null $periode La campagne et la période de l'écran.
     * @param array            $criteres Les critères de l'écran (search, matricule…).
     */
    public function __construct(User $user, ?CampagnePeriode $periode, array $criteres = [])
    {
        $this->periode = $periode;
        $this->criteres = $criteres;
        $this->liste = new FarmerListService($user, $periode);
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * Les producteurs à exporter : la requête de l'écran, plus les deux valeurs
     * que seul le fichier utilise.
     *
     * ⚠️ UN ORDRE TOTAL EST OBLIGATOIRE, PAS COSMÉTIQUE. L'export avance par
     * paquets, et chaque paquet est une requête « LIMIT n OFFSET m ». Si l'ordre
     * n'est pas total, une base est libre de renvoyer les ex æquo différemment
     * d'un paquet à l'autre : un producteur apparaît deux fois pendant qu'un
     * autre n'apparaît JAMAIS dans le fichier. Le symptôme est vicieux — un
     * fichier d'apparence normale, avec le bon nombre de lignes.
     *
     * Le tri du service se termine déjà par « farmers.id », donc l'ordre est
     * total. On ne le refait pas ici : le refaire masquerait une régression si
     * quelqu'un le retirait là-bas.
     */
    public function query(): Builder
    {
        return $this->liste->query($this->criteres)
            ->addSelect($this->valeursDuFichier());
    }

    /**
     * ============================================================================
     *  LES DEUX VALEURS QUE SEUL L'EXPORT UTILISE
     * ============================================================================
     *
     * ⚠️ ELLES EXISTENT À CAUSE D'UN PIÈGE DES LECTURES PAR PAQUETS, ET IL FAUT
     * LE CONNAÎTRE.
     *
     * **lazy() et cursor() N'APPLIQUENT PAS LE PRÉCHARGEMENT DES RELATIONS** au
     * sens où l'écran l'entend : chaque paquet recharge, et toucher à
     * `$row->agribusiness->delegation` déclencherait deux requêtes PAR
     * PRODUCTEUR EXPORTÉ. Sur une campagne entière, c'est l'export qui ne se
     * termine pas.
     *
     * Elles ne sont PAS ajoutées à la requête de l'écran : celui-ci n'en a pas
     * besoin (ses relations sont bien préchargées par get()), et on ne fait pas
     * payer à chaque affichage ce qui ne sert qu'au fichier.
     *
     * @return array<string, \Illuminate\Database\Query\Builder>
     */
    private function valeursDuFichier(): array
    {
        // Le nom de la délégation de la COOPÉRATIVE : le REPLI de la cellule
        // « Département/Délégation », pour les producteurs dont
        // farmers.delegation est vide.
        $delegation = DB::table('agribusinesses')
            ->join('delegations', 'delegations.id', '=', 'agribusinesses.delegation_id')
            ->select('delegations.delegation_name')
            ->whereColumn('agribusinesses.id', 'farmers.agribusiness_id')
            ->limit(1);

        // Le quota du producteur sur la campagne retenue. getQuotaFarmers()
        // renvoyait 0 quand il n'y avait pas de ligne : COALESCE fait pareil.
        $quota = DB::table('quota_farmers')
            ->selectRaw('COALESCE(MAX(quota_farmers.quota), 0)')
            ->whereColumn('quota_farmers.farmer_id', 'farmers.id');

        $campagne = $this->periode ? $this->periode->campagneId() : null;

        if ($campagne) {
            $quota->where('quota_farmers.year_id', '=', $campagne);
        } else {
            // Aucune campagne retenue : 0, comme avant. Surtout pas le quota
            // d'une campagne passée, qui ne voudrait rien dire ici.
            $quota->whereRaw('1 = 0');
        }

        return [
            'delegation_name' => $delegation,
            'quota' => $quota,
        ];
    }

    // ------------------------------------------------------------------------
    // LES LIGNES DU FICHIER
    // ------------------------------------------------------------------------

    /**
     * Les en-têtes du classeur, dans l'ordre des colonnes.
     *
     * ⚠️ CE SONT LES INTITULÉS QUE REÇOIVENT LES UTILISATEURS. Les renommer
     * renomme les colonnes du fichier et casse les traitements que quelqu'un
     * aurait pu bâtir dessus. Les six premiers sont repris à l'identique de
     * l'ancien export ; « Dernière activité » est ajoutée EN FIN de ligne, la
     * position la moins susceptible de casser une lecture par index.
     */
    public const ENTETES = [
        'Matricule',
        'Nom et prénoms',
        'Département/Délégation',
        'Qte vendue /Quota',
        'Montant réglé (FCFA)',
        'Montant réglé en PUSH / CASH (FCFA)',
        'Dernière activité',
    ];

    /**
     * UNE ligne du fichier.
     *
     * ⚠️ C'est le SEUL endroit où les cellules sont fabriquées, et cette méthode
     * est appelée pour CHAQUE producteur exporté : elle ne doit JAMAIS interroger
     * la base. Toutes les valeurs dont elle a besoin sont portées par la requête.
     *
     * @return array<string, string|null>
     */
    public function ligne($row): array
    {
        $push = format_amount($row->push_amount);
        $especes = format_amount($row->paid_amount - $row->push_amount);

        return [
            'Matricule' => $row->identifier,
            'Nom et prénoms' => trim($row->civility . ' ' . $row->lastname . ' ' . $row->firstname . ' ' . $row->phone),
            'Département/Délégation' => $this->departementDelegation($row),
            'Qte vendue /Quota' => ($row->sold_weight + 0) . ' / ' . ($row->quota + 0),
            'Montant réglé (FCFA)' => format_amount($row->paid_amount),
            'Montant réglé en PUSH / CASH (FCFA)' => $push . ' / ' . $especes,
            'Dernière activité' => isset($row->last_activity) && $row->last_activity
                ? date('d-m-Y', strtotime($row->last_activity))
                : '',
        ];
    }

    /**
     * La cellule « Département/Délégation », avec la MÊME règle que l'écran
     * (backend/farmer/department.blade.php) : le département et la délégation du
     * producteur, la délégation de sa coopérative en repli.
     *
     * ⚠️ Le repli lit la sous-requête `delegation_name`, PAS la relation — voir
     * valeursDuFichier().
     *
     * Deux valeurs identiques ne sont pas répétées : le département et la
     * délégation portent très souvent le même nom.
     */
    private function departementDelegation($row): string
    {
        $departement = trim((string) ($row->departement ?? ''));
        $delegation = trim((string) ($row->delegation ?? '')) ?: trim((string) ($row->delegation_name ?? ''));

        if ($delegation !== '' && strcasecmp($delegation, $departement) === 0) {
            $delegation = '';
        }

        $parties = array_filter([$departement, $delegation], fn ($v) => $v !== '');

        // Aucune des deux valeurs : un tiret, comme avant — pas une cellule vide,
        // qui se confondrait avec une colonne oubliée à la lecture du fichier.
        return $parties ? implode(' / ', $parties) : '-';
    }

    // ------------------------------------------------------------------------
    // L'ÉCRITURE
    // ------------------------------------------------------------------------

    /**
     * Écrit le classeur, ligne par ligne, à mémoire constante.
     *
     * ⚠️ **NE JAMAIS REMPLACER CETTE BOUCLE PAR UN `get()` SUIVI D'UN
     * `Excel::raw()`.** C'est ce que faisait l'ancien export, et c'est ce qui
     * imposait de découper en lots de 1 000 — donc d'envoyer un courriel par lot.
     *
     * @return int Le nombre de producteurs écrits.
     */
    public function ecrireClasseur(string $cheminDestination): int
    {
        $classeur = new StreamingXlsxWriter('Producteurs');
        $classeur->ecrireEntetes(self::ENTETES);

        $ecrites = 0;

        foreach ($this->query()->lazy(self::TAILLE_PAQUET) as $row) {
            $classeur->ecrireLigne(array_values($this->ligne($row)));
            $ecrites++;
        }

        $classeur->fermer($cheminDestination);

        return $ecrites;
    }

    /**
     * ⚠️ TOUTES LES LIGNES EN MÉMOIRE, D'UN SEUL COUP — À N'UTILISER QUE POUR
     * VÉRIFIER LE CONTENU.
     *
     * **Le fichier réel ne passe PAS par ici** : il est écrit en flux. S'en
     * servir en production ramènerait le plafond mémoire qu'on vient justement
     * de faire sauter.
     */
    public function rows(): array
    {
        $data = [];

        foreach ($this->query()->lazy(self::TAILLE_PAQUET) as $row) {
            $data[] = $this->ligne($row);
        }

        return $data;
    }
}
