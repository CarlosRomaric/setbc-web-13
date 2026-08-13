<?php

namespace App\Services\Agribusiness;

use App\Exports\StreamingXlsxWriter;
use App\Models\Agribusiness;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * ============================================================================
 *  LES LIGNES DE L'EXTRACTION EXCEL DES COOPÉRATIVES
 * ============================================================================
 *
 * Le fichier est ENVOYÉ PAR MAIL depuis un job de queue. Deux conséquences qui
 * commandent tout ce fichier :
 *
 *  1. **Une fois parti, il ne se rattrape pas.** D'où un cloisonnement traité
 *     avec le même sérieux que celui d'un écran, et testé à part
 *     (AgribusinessExportScopeTest).
 *
 *  2. **Un job n'a NI SESSION NI UTILISATEUR CONNECTÉ.** Une classe qui appelle
 *     « session() » y reçoit silencieusement null et calcule faux, sans lever la
 *     moindre erreur. C'est très exactement ce qui se passait : l'export
 *     appelait Agribusiness::agribusinessBuyQuery(), qui lit
 *     « session('speculation_id') » — donc l'export retombait TOUJOURS sur le
 *     Cacao, quelle que soit la spéculation choisie à l'écran. Ici, tout est
 *     REMIS au service : il ne peut plus se tromper de contexte.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ L'EXPORT N'EST PAS PAGINÉ — C'EST CE QUI CHANGE TOUT
 * ----------------------------------------------------------------------------
 *
 * Un écran affiche dix lignes ; une requête de trop par ligne y passe inaperçue.
 * L'export, lui, traverse TOUT le périmètre de l'utilisateur. Les deux colonnes
 * chiffrées appelaient chacune une méthode de modèle par coopérative :
 *
 *      Stock::agribusinessVerifiedStockQuery()  -> 5 requêtes
 *      Agribusiness::agribusinessBuyQuery()     -> 3 requêtes
 *
 * Soit huit requêtes PAR COOPÉRATIVE, c'est-à-dire des dizaines de milliers pour
 * un seul fichier. Les valeurs arrivent désormais avec la requête, via
 * AgribusinessMetrics — la même classe que l'écran, pour que le fichier et
 * l'écran ne puissent pas afficher deux chiffres différents.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE PÉRIMÈTRE DE L'EXPORT N'EST PAS CELUI DE L'ÉCRAN
 * ----------------------------------------------------------------------------
 *
 * Ce n'est pas un oubli, c'est un choix, et il faut le connaître avant de
 * « simplifier » ce fichier en le branchant sur AgribusinessListService :
 *
 *      profil                  à l'écran              dans le fichier
 *      ---------------------------------------------------------------
 *      ADMIN / DEV / PANELYS   tout                   tout
 *      CONSEIL                 (voir ci-dessous)      tout
 *      DELEGATION              sa délégation          sa délégation
 *      COOPERATIVE / ADG       toute sa délégation    sa seule coopérative
 *
 * ⚠️ **CONSEIL EST UN PROFIL NATIONAL, PAS RÉGIONAL.** C'est le Conseil du Café-
 * Cacao : son périmètre est le pays entier, et il exporte donc TOUTES les
 * coopératives. Le profil borné à une seule délégation, c'est DELEGATION.
 *
 * Les deux se ressemblent dans le code — tous deux sont des profils de
 * supervision, tous deux ouvrent le tableau de bord d'une coopérative — mais ils
 * n'ont pas la même étendue. Ne pas « harmoniser » les deux branches.
 *
 * La ligne des profils coopérative est plus RESTRICTIVE dans le fichier que sur
 * l'écran. Les aligner donnerait à ces profils un fichier contenant les
 * coopératives de leurs voisines : ce serait un élargissement d'accès déguisé en
 * cohérence. On garde donc le périmètre étroit.
 */
class AgribusinessExportService
{
    /**
     * La taille des paquets de lecture.
     *
     * ⚠️ C'est un curseur entre mémoire et nombre d'allers-retours, pas un
     * réglage à maximiser. 500 lignes, c'est une douzaine de requêtes pour 5 000
     * coopératives — et une empreinte qui ne dépend plus du total. L'augmenter
     * beaucoup ramènerait le problème qu'on vient de résoudre.
     */
    private const TAILLE_PAQUET = 500;

    /** Les profils bornés à LEUR SEULE coopérative. */
    private const PROFILS_COOPERATIVE = ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'];

    /**
     * Les profils bornés à LEUR délégation.
     *
     * ⚠️ CONSEIL N'EST PAS DANS CETTE LISTE, ET CE N'EST PAS UN OUBLI. Le Conseil
     * du Café-Cacao a un périmètre NATIONAL : il exporte toutes les coopératives
     * du pays. Le profil régional, c'est DELEGATION.
     *
     * Les deux se ressemblent — même allure de profil superviseur, mêmes accès au
     * tableau de bord d'une coopérative — et l'un a déjà été ajouté ici par erreur,
     * ce qui privait le Conseil de la quasi-totalité de son export.
     */
    private const PROFILS_DELEGATION = ['DELEGATION'];

    /** L'utilisateur pour qui le fichier est produit. */
    private $user;

    /** Les valeurs calculées, partagées avec l'écran (voir AgribusinessMetrics). */
    private $metrics;

    /** Bornes de période sur la date de création, saisies dans la fenêtre d'export. */
    private $startDate;

    private $endDate;

    /**
     * @param User        $user          L'utilisateur pour qui le fichier est produit.
     * @param string|null $speculationId La spéculation choisie à l'écran, ou « tout ».
     * @param mixed       $yearId        La campagne choisie à l'écran, 0 ou null si aucune.
     * @param string|null $startDate     Borne basse (Y-m-d) sur la date de création.
     * @param string|null $endDate       Borne haute (Y-m-d) sur la date de création.
     */
    public function __construct(User $user, $speculationId = null, $yearId = null, $startDate = null, $endDate = null)
    {
        $this->user = $user;
        $this->metrics = new AgribusinessMetrics($speculationId, $yearId);
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    // ------------------------------------------------------------------------
    // LA REQUÊTE
    // ------------------------------------------------------------------------

    /**
     * Les coopératives à exporter, cloisonnées et bornées à la période.
     *
     * ⚠️ Le « select » explicite n'est pas cosmétique : sans lui, on rapatrie
     * toute la fiche de chaque coopérative pour n'en écrire que six champs — sur
     * un export non paginé, cela se paie en mémoire.
     */
    public function query(): Builder
    {
        $query = Agribusiness::query()
            ->select([
                'agribusinesses.id',
                'agribusinesses.reference',
                'agribusinesses.sigle',
                'agribusinesses.name',
                'agribusinesses.phone',
            ])
            ->addSelect([
                'delegation_name' => $this->metrics->delegationName(),
                'purchased_weight' => $this->metrics->purchasedWeight(),
                'bought_weight' => $this->metrics->boughtWeight(),
                'loaded_weight' => $this->metrics->loadedWeight(),
            ])
            // ⚠️ Le préfixe « SC » sépare les coopératives des ACHETEURS, qui
            // vivent dans la même table. Le retirer les ferait apparaître dans le
            // fichier sans la moindre erreur visible.
            ->where('agribusinesses.reference', 'like', AgribusinessListService::PREFIXE_REFERENCE . '%')
            /**
             * ⚠️ LE DÉPARTAGE PAR « id » N'EST PAS COSMÉTIQUE : SANS LUI, DES
             * LIGNES PEUVENT MANQUER DANS LE FICHIER.
             *
             * L'export ne lit pas tout d'un coup : il avance par paquets, et
             * chaque paquet est une requête « LIMIT n OFFSET m ». Or « created_at »
             * n'est PAS unique — des coopératives créées par un même import en
             * masse partagent la seconde près la même date.
             *
             * Une base est libre de renvoyer des ex æquo dans l'ordre qui l'arrange,
             * et cet ordre peut CHANGER d'une requête à l'autre. Deux paquets
             * successifs peuvent donc se recouvrir : une coopérative apparaît deux
             * fois pendant qu'une autre n'apparaît JAMAIS dans le fichier.
             *
             * Le symptôme est particulièrement vicieux — un fichier qui a l'air
             * normal, avec le bon nombre de lignes, mais dont une coopérative est
             * absente. En ajoutant l'identifiant, unique, l'ordre devient total :
             * il n'y a plus d'ex æquo à départager, donc plus de recouvrement.
             */
            ->orderByDesc('agribusinesses.created_at')
            ->orderBy('agribusinesses.id');

        $this->appliquerCloisonnement($query);
        $this->appliquerPeriode($query);

        return $query;
    }

    /**
     * 🔐 QUI EXPORTE QUELLES COOPÉRATIVES. Voir le tableau en tête de classe.
     *
     * ⚠️ Les deux branches bornées FERMENT quand elles ne savent pas répondre.
     * Un « where(colonne, null) » ne correspond à aucune ligne en SQL : un compte
     * DELEGATION sans délégation, ou un compte coopérative sans coopérative,
     * obtient donc un fichier vide plutôt qu'un fichier complet. C'est la seule
     * issue acceptable pour un profil dont le périmètre est censé être RESTREINT :
     * ne pas savoir le calculer ne doit pas valoir permission de tout voir.
     *
     * ⚠️ Cela ne concerne PAS les profils nationaux (CONSEIL, administrateur,
     * développeur, Panelys) : eux n'ont aucune restriction à calculer, leur
     * périmètre EST le pays.
     */
    private function appliquerCloisonnement(Builder $query): void
    {
        $type = $this->user->type;

        if (in_array($type, self::PROFILS_DELEGATION, true)) {
            $query->where('agribusinesses.delegation_id', $this->user->delegation_id);

            return;
        }

        if (in_array($type, self::PROFILS_COOPERATIVE, true)) {
            $query->where('agribusinesses.id', $this->user->agribusiness_id);

            return;
        }

        // Tout le reste — administrateur, développeur, agent Panelys — exporte
        // l'ensemble des coopératives, comme à l'écran.
    }

    /** La période saisie dans la fenêtre d'export, sur la date de création. */
    private function appliquerPeriode(Builder $query): void
    {
        if ($this->startDate) {
            $query->where('agribusinesses.created_at', '>=', $this->startDate . ' 00:00:00');
        }

        if ($this->endDate) {
            $query->where('agribusinesses.created_at', '<=', $this->endDate . ' 23:59:59');
        }
    }

    // ------------------------------------------------------------------------
    // LES LIGNES DU FICHIER
    // ------------------------------------------------------------------------

    /**
     * Les en-têtes du classeur, dans l'ordre des colonnes.
     *
     * ⚠️ CE SONT LES INTITULÉS QUE REÇOIVENT LES UTILISATEURS. Les renommer
     * renomme les colonnes du fichier, et casse les traitements que quelqu'un
     * aurait pu bâtir dessus — y compris la coquille historique « Delegation
     * régionale », conservée telle quelle pour cette raison.
     */
    public const ENTETES = [
        'Identifiant',
        'Sigle',
        'Nom Coopérative',
        'Delegation régionale',
        'Contact',
        'Qté en stock (Kg)',
        'Qté achetée (Kg)',
    ];

    /**
     * UNE ligne du fichier, à partir d'une coopérative.
     *
     * ⚠️ C'est le SEUL endroit où les cellules sont fabriquées. Le classeur est
     * écrit ligne par ligne, en flux (voir App\Exports\AgribusinessExport), et
     * cette méthode est appelée pour chacune : elle ne doit donc JAMAIS
     * interroger la base. Toutes les valeurs dont elle a besoin sont déjà
     * portées par la requête (voir query() et AgribusinessMetrics).
     *
     * Les clés sont conservées — elles ne servent plus d'en-têtes, mais elles
     * rendent la ligne lisible en test et à la relecture.
     *
     * @return array<string, string|null>
     */
    public function ligne($row): array
    {
        return [
            'Identifiant' => $row->reference,
            'Sigle' => $row->sigle,
            'Nom Coopérative' => $row->name,
            'Delegation régionale' => $row->delegation_name,
            'Contact' => $this->formaterTelephone($row->phone),
            // Le stock est une SOUSTRACTION : acheté par les délégués moins
            // chargé par les ADG. Voir AgribusinessMetrics::boughtWeight().
            'Qté en stock (Kg)' => format_amount($row->bought_weight - $row->loaded_weight),
            // ⚠️ L'espace final vient du code d'origine. Il est conservé : ces
            // cellules sont du texte de toute façon (format_amount sépare les
            // milliers par une espace), et modifier le contenu d'un fichier que
            // des gens retraitent n'est pas une décision de refactorisation.
            'Qté achetée (Kg)' => format_amount($row->purchased_weight) . ' ',
        ];
    }

    /**
     * ============================================================================
     *  ÉCRIT LE CLASSEUR, LIGNE PAR LIGNE, À MÉMOIRE CONSTANTE
     * ============================================================================
     *
     * C'est LE chemin de production. Rien n'est accumulé : une coopérative lue,
     * une ligne écrite sur le disque.
     *
     * ⚠️ **NE JAMAIS REMPLACER CETTE BOUCLE PAR « rows() ».** Cette dernière
     * ramène tout en mémoire, ce qui faisait mourir l'export au-delà de ~7 500
     * coopératives sur un worker limité à 128 Mo. Voir StreamingXlsxWriter pour
     * les mesures et les trois autres pistes écartées.
     *
     * ⚠️ « lazy() » plutôt que « cursor() » : les lignes défilent par paquets, ce
     * qui laisse la connexion libre entre deux paquets. Sur SQL Server, lancer
     * une requête pendant qu'un curseur est ouvert sur la même connexion est un
     * échec classique du pilote, pas un simple ralentissement.
     *
     * @return int Le nombre de coopératives écrites.
     */
    public function ecrireClasseur(string $cheminDestination): int
    {
        $classeur = new StreamingXlsxWriter('Coopératives');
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
     * **Le fichier réel ne passe PAS par ici** : il est écrit en flux, ligne par
     * ligne (App\Exports\AgribusinessExport). Cette méthode existe pour les
     * tests, où quelques dizaines de coopératives tiennent sans difficulté.
     *
     * S'en servir dans du code de production ramènerait le plafond mémoire qu'on
     * vient justement de faire sauter : mesuré, l'ancienne version qui empilait
     * ainsi toutes les lignes puis fabriquait le classeur en mémoire mourait
     * au-delà de ~7500 coopératives, sur un worker limité à 128 Mo.
     *
     * ⚠️ « lazy(500) » plutôt que « cursor() » : les lignes défilent par paquets,
     * ce qui laisse la connexion libre entre deux paquets. Sur SQL Server, lancer
     * une requête pendant qu'un curseur est ouvert sur la même connexion est un
     * échec classique du pilote, pas un simple ralentissement.
     */
    public function rows(): array
    {
        $data = [];

        foreach ($this->query()->lazy(500) as $row) {
            $data[] = $this->ligne($row);
        }

        return $data;
    }

    /**
     * Le numéro par groupes de deux chiffres, comme à l'écran.
     *
     * ⚠️ Le cas vide est traité explicitement : « str_split('', 2) » ne renvoie
     * pas la même chose selon la version de PHP — un tableau contenant une chaîne
     * vide avant PHP 8.2, un tableau vide à partir de 8.2. S'en remettre à ce
     * comportement, c'est écrire du code dont le résultat change en changeant de
     * serveur.
     *
     * La version d'origine testait aussi une colonne « sender ». Elle N'EXISTE
     * PAS sur « agribusinesses » (vérifié : 18 colonnes, aucune « sender ») : la
     * branche n'a donc jamais été empruntée. Elle venait d'un copier-coller de la
     * vue backend/user/phone-splitter, partagée avec des écrans qui, eux, ont
     * bien cette colonne.
     */
    private function formaterTelephone($numero): string
    {
        $numero = (string) $numero;

        if ($numero === '') {
            return '';
        }

        return implode(' ', str_split($numero, 2));
    }
}
