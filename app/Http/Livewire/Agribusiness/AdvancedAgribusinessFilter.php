<?php

namespace App\Http\Livewire\Agribusiness;

use App\Models\Delegation;
use App\Services\Agribusiness\AgribusinessListService;
use App\Services\Ccc\AgrementMiroir;
use App\Support\CampagnePeriode;
use Livewire\Component;

/**
 * ============================================================================
 *  LA RECHERCHE MULTICRITÈRE DES COOPÉRATIVES
 * ============================================================================
 *
 * Le pendant, pour la liste des coopératives, de ce que
 * Farmer\AdvancedFarmerFilter fait pour les producteurs : on choisit jusqu'à 4
 * critères dans un menu, on les renseigne, on valide, et la table se met à jour.
 *
 * Les deux écrans doivent rester cohérents : l'utilisateur passe de l'un à
 * l'autre, et c'est le même geste qu'il refait.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI DIFFÈRE DE L'ÉCRAN DES PRODUCTEURS, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 *  1. **PAS D'OPTION « TOUTES LES CAMPAGNES ».** Les colonnes de cet écran —
 *     quantité achetée, quantité chargée, producteurs actifs — n'ont aucun sens
 *     hors d'une campagne : les cumuler depuis 2022 produirait un classement que
 *     personne ne sait interpréter.
 *
 *  2. **DEUX CRITÈRES SONT CONDITIONNELS.** « Délégation régionale » n'a de sens
 *     que pour un profil national, et « Agrément » que si le miroir CCC répond
 *     pour la campagne. Voir criteresProposes().
 *
 * ⚠️ Ce composant ne filtre RIEN lui-même : il rassemble des valeurs et les
 * émet. C'est AgribusinessTable qui décide de ce qu'elles veulent dire — et qui,
 * seul, sait garder le cloisonnement.
 */
class AdvancedAgribusinessFilter extends Component
{
    public $activeFilters = [];

    public $filterValues = [];

    public $showFilterMenu = false;

    /**
     * ⚠️ TOUS LES CRITÈRES NE SONT PAS PROPOSÉS À TOUT LE MONDE. Cette table est
     * le catalogue complet ; criteresProposes() en retire ce qui n'a pas de sens
     * pour l'utilisateur ou pour la campagne en cours.
     *
     * La CLÉ est ce qu'AgribusinessTable reconnaîtra. En ajouter une ici sans la
     * traiter là-bas ne produit rien : le filtre est ignoré, pas une erreur.
     */
    public $availableFilters = [
        'matricule'   => 'Matricule',
        'nom'         => 'Nom de coopérative',
        'sigle'       => 'Sigle',
        'departement' => 'Département',
        'delegation'  => 'Délégation régionale',
        'campagne'    => 'Campagne',
        'periode'     => "Période d'activité",
        'activite'    => 'Activité',
        'agrement'    => 'Agrément',
    ];

    /**
     * La délégation posée par « Consulter les coopératives » depuis une
     * délégation régionale.
     *
     * ⚠️ Elle est lue AU MONTAGE SEULEMENT, et devient un critère ordinaire que
     * l'utilisateur peut retirer. C'est toute la différence avec l'ancien
     * dispositif, qui la posait EN SESSION : elle restait alors collée à
     * l'utilisateur sur tous ses écrans, sans moyen de s'en défaire.
     */
    public $delegationPreselectionnee = null;

    protected $listeners = [
        'resetAdvancedFilters' => 'resetFilters',
    ];

    public function mount($delegationPreselectionnee = null)
    {
        $this->delegationPreselectionnee = $delegationPreselectionnee;

        if (! $delegationPreselectionnee) {
            return;
        }

        $this->activeFilters[] = 'delegation';
        $this->filterValues['delegation'] = (string) $delegationPreselectionnee;

        /**
         * ⚠️ ON N'ÉMET PAS ICI, ET C'EST DÉLIBÉRÉ.
         *
         * Un événement émis au montage n'atteint le tableau qu'APRÈS le premier
         * rendu : la liste partait complète, puis se réduisait sous les yeux de
         * l'utilisateur. Le tableau sème donc le même critère de son côté, depuis
         * le même paramètre d'URL (voir AgribusinessTable::mount), et le premier
         * rendu est juste du premier coup.
         *
         * Émettre en plus ne corrigerait rien et coûterait un aller-retour
         * supplémentaire au chargement de chaque page.
         *
         * Ce panneau reste la SOURCE pour la suite : dès que l'utilisateur
         * valide, son émission remplace le tableau de critères en entier, cette
         * délégation comprise — c'est ainsi qu'elle se retire.
         */
    }

    // ------------------------------------------------------------------------
    // CE QUE LE MENU PROPOSE
    // ------------------------------------------------------------------------

    /**
     * Les critères réellement proposés à CET utilisateur, pour CETTE campagne.
     *
     * @return array<string, string>
     */
    public function criteresProposes(): array
    {
        $criteres = $this->availableFilters;

        /**
         * ⚠️ **LE CONSEIL DOIT AVOIR LE FILTRE DE DÉLÉGATION.** Il en avait été
         * privé une fois : la condition ne citait qu'administrateur, développeur
         * et agent Panelys. Or le Conseil est un profil NATIONAL, il voit toutes
         * les délégations — et c'est par ce filtre que « Consulter les
         * coopératives » depuis une délégation régionale arrive préréglé.
         *
         * Les profils bornés à UNE délégation ne l'ont pas : il ne leur
         * proposerait que la leur.
         */
        if (! $this->voitToutesLesDelegations()) {
            unset($criteres['delegation']);
        }

        /**
         * ⚠️ LE FILTRE D'AGRÉMENT N'EST PROPOSÉ QUE SI LE RÉFÉRENTIEL RÉPOND.
         *
         * Un miroir d'agréments vide veut dire « l'import n'a pas tourné pour
         * cette campagne », jamais « personne n'est agréé ». Le proposer alors
         * donnerait une liste « Non agréées » contenant TOUTES les coopératives
         * du pays — une réponse fausse, que rien ne signalerait. Mieux vaut un
         * critère absent, qui se remarque.
         */
        if (! $this->agrementConnu()) {
            unset($criteres['agrement']);
        }

        return $criteres;
    }

    private function voitToutesLesDelegations(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        return $user->isAdmin()
            || $user->isDeveloper()
            || $user->isPanelysAgent()
            || $user->type === 'CONSEIL';
    }

    /**
     * Le miroir d'agréments répond-il pour la campagne retenue ?
     *
     * ⚠️ On interroge le miroir DIRECTEMENT plutôt que de construire un
     * AgribusinessListService : celui-ci demande l'utilisateur, la délégation, la
     * spéculation et la campagne de session pour n'en tirer, ici, qu'un booléen.
     * La règle, elle, reste celle du service — même campagne CCC, même miroir.
     */
    public function agrementConnu(): bool
    {
        $campagne = $this->periode()->campagneCcc();

        return $campagne !== null && app(AgrementMiroir::class)->renseigne($campagne);
    }

    /** La campagne retenue : celle choisie, ou celle de la session. */
    private function periode(): CampagnePeriode
    {
        return CampagnePeriode::pour(
            $this->filterValues['campagne'] ?? null ?: session()->get('year_id')
        );
    }

    /**
     * ============================================================================
     *  LA PÉRIODE EST SUBORDONNÉE À LA CAMPAGNE
     * ============================================================================
     *
     * Même règle que sur l'écran des producteurs, arrêtée avec le tech lead : on
     * ne choisit une période QUE si l'on a d'abord choisi la campagne.
     *
     * Ce n'est pas une contrainte d'écran, c'est le sens de la période. « Du
     * 01/01 au 01/06 » ne désigne pas les mêmes achats selon la campagne, et une
     * campagne peut parfaitement ne pas recouvrir cette fenêtre.
     */
    public function periodeEstOuverte(): bool
    {
        return in_array('campagne', $this->activeFilters, true);
    }

    // ------------------------------------------------------------------------
    // LES LISTES DÉROULANTES
    // ------------------------------------------------------------------------

    /**
     * ⚠️ L'option vide porte le NOM de la campagne réellement appliquée par
     * défaut, et non un « — choisir — » muet : sans ce libellé, l'utilisateur ne
     * saurait pas sur quelle campagne il lit ses chiffres.
     *
     * ⚠️ Et il n'y a PAS d'option « toutes les campagnes », contrairement aux
     * producteurs — voir l'en-tête de classe.
     *
     * @return array<string, string>
     */
    public function optionsCampagnes(): array
    {
        $campagne = CampagnePeriode::pour(session()->get('year_id'))->campagne();

        $options = [
            '' => $campagne ? $campagne->name . ' (par défaut)' : 'Campagne en cours',
        ];

        return $options + CampagnePeriode::options();
    }

    /** @return array<string, string> */
    public function optionsActivite(): array
    {
        return [
            '' => 'Toutes',
            AgribusinessListService::ACTIVE => 'Actives (ont acheté)',
            AgribusinessListService::INACTIVE => 'Inactives (aucun achat)',
        ];
    }

    /** @return array<string, string> */
    public function optionsAgrement(): array
    {
        return [
            '' => 'Tous',
            AgribusinessListService::AGREEE => 'Agréées',
            AgribusinessListService::NON_AGREEE => 'Non agréées',
        ];
    }

    /**
     * ============================================================================
     *  LES DÉPARTEMENTS — UNE LISTE, PLUS UN CHAMP DE TEXTE
     * ============================================================================
     *
     * Le critère « Département » était une saisie libre, comparée au DÉBUT de la
     * valeur. Il fallait donc connaître l'orthographe exacte, et une faute de
     * frappe rendait zéro ligne sans rien expliquer.
     *
     * ⚠️ LA LISTE SUIT LA DÉLÉGATION CHOISIE. Si le critère « Délégation
     * régionale » est actif et renseigné, seuls les départements de cette
     * délégation sont proposés — comme dans le formulaire d'inscription, où le
     * département se charge déjà en fonction de la délégation. C'est gratuit :
     * le service prend déjà une délégation et en fait son périmètre.
     *
     * ⚠️ ET C'EST POUR ÇA QUE updated() EXISTE PLUS BAS. Une liste qui rétrécit
     * peut ne plus contenir le département déjà choisi : la valeur resterait en
     * mémoire, invisible dans le menu, et l'écran filtrerait sur un département
     * que plus personne ne voit affiché.
     *
     * @return array<string, string>
     */
    public function optionsDepartements(): array
    {
        $departements = $this->service()->departementsDisponibles();

        // La clé vaut le libellé : la colonne filtrée contient le nom lui-même,
        // pas un identifiant.
        return ['' => 'Tous les départements']
            + array_combine($departements, $departements);
    }

    /**
     * Le service, muni du contexte de l'écran.
     *
     * ⚠️ LA DÉLÉGATION PASSÉE EST CELLE DU CRITÈRE, quand il y en a un, sinon
     * celle de la session. C'est ce qui produit la cascade : le service borne
     * son périmètre à cette délégation, donc les départements aussi.
     *
     * ⚠️ Specülation et campagne sont à null : la liste des départements n'en
     * dépend pas, et les demander ferait croire le contraire.
     */
    private function service(): AgribusinessListService
    {
        return new AgribusinessListService(
            auth()->user(),
            $this->filterValues['delegation'] ?? null ?: session()->get('delegation_id'),
            null,
            null
        );
    }

    /** @return array<string, string> */
    public function optionsDelegations(): array
    {
        return ['' => 'Toutes les délégations']
            + Delegation::orderBy('identifier')->pluck('delegation_name', 'id')->toArray();
    }

    // ------------------------------------------------------------------------
    // LE MENU
    // ------------------------------------------------------------------------

    /** Quatre critères au maximum : au-delà, l'écran devient illisible. */
    public function addFilter($filterKey)
    {
        // Un critère non proposé à cet utilisateur ne s'ajoute pas, même par une
        // requête forgée à la main : le menu n'est que la moitié visible de la
        // règle.
        if (! array_key_exists($filterKey, $this->criteresProposes())) {
            return;
        }

        // La période sans campagne n'a pas de sens : on refuse plutôt que de
        // l'accepter et de l'ignorer plus tard, ce qui ne se verrait pas.
        if ($filterKey === 'periode' && ! $this->periodeEstOuverte()) {
            return;
        }

        if (! in_array($filterKey, $this->activeFilters) && count($this->activeFilters) < 4) {
            $this->activeFilters[] = $filterKey;

            // La période porte DEUX valeurs ; l'initialiser à '' ferait échouer
            // « filterValues.periode.du » côté vue.
            $this->filterValues[$filterKey] = $filterKey === 'periode'
                ? ['du' => '', 'au' => '']
                : '';

            $this->showFilterMenu = false;
        }
    }

    /**
     * Livewire appelle ceci à chaque valeur modifiée.
     *
     * ⚠️ CHANGER DE DÉLÉGATION PEUT INVALIDER LE DÉPARTEMENT DÉJÀ CHOISI. Sans
     * cette remise à zéro, la valeur resterait dans filterValues alors qu'elle
     * a disparu du menu : l'utilisateur lirait « Tous les départements » et
     * recevrait une liste filtrée sur un département invisible. C'est le défaut
     * que ce panneau a déjà connu avec « selected » — un écran qui annonce un
     * périmètre et en montre un autre, sans la moindre erreur.
     *
     * On ne vide QUE si le département retenu n'est plus proposé : changer de
     * délégation pour une autre qui contient le même département ne doit pas
     * effacer un choix encore valable.
     */
    public function updated($name)
    {
        if ($name !== 'filterValues.delegation') {
            return;
        }

        $choisi = $this->filterValues['departement'] ?? '';

        if ($choisi === '' || array_key_exists($choisi, $this->optionsDepartements())) {
            return;
        }

        $this->filterValues['departement'] = '';
    }

    public function removeFilter($filterKey)
    {
        $this->activeFilters = array_diff($this->activeFilters, [$filterKey]);
        unset($this->filterValues[$filterKey]);

        // ⚠️ RETIRER LA CAMPAGNE EMPORTE LA PÉRIODE. La laisser seule afficherait
        // une carte de dates qui ne serait plus appliquée : un critère visible et
        // sans effet.
        if ($filterKey === 'campagne') {
            $this->activeFilters = array_diff($this->activeFilters, ['periode']);
            unset($this->filterValues['periode']);
        }

        // array_diff conserve les clés : sans remise à plat, activeFilters
        // devient un tableau troué que Livewire sérialise en objet.
        $this->activeFilters = array_values($this->activeFilters);
    }

    // ------------------------------------------------------------------------
    // L'ÉMISSION
    // ------------------------------------------------------------------------

    public function applyFilters()
    {
        $cleaned = $this->filterValues;

        /**
         * ⚠️ TRADUCTION VERS LES CLÉS QU'AgribusinessTable LIT.
         *
         * L'écran parle de « delegation », « activite », « agrement »,
         * « campagne » et « periode » ; le tableau, lui, attend les noms qu'avaient
         * ces filtres du temps du menu déroulant du socle. Les renommer d'un seul
         * côté ne lève RIEN : le critère est ignoré, et l'écran montre un
         * périmètre plus large que celui demandé, sans le dire.
         */
        $traductions = [
            'delegation' => 'delegation_filter',
            'activite' => 'activity_status',
            'agrement' => 'agrement_status',
            'campagne' => 'year_id',
        ];

        foreach ($traductions as $ecran => $tableau) {
            if (array_key_exists($ecran, $cleaned)) {
                $cleaned[$tableau] = $cleaned[$ecran];
                unset($cleaned[$ecran]);
            }
        }

        if (array_key_exists('periode', $cleaned)) {
            // ⚠️ DERNIER REMPART : des dates sans campagne produiraient un filtre
            // que personne n'a choisi.
            if ($this->periodeEstOuverte()) {
                $cleaned['activity_start'] = $cleaned['periode']['du'] ?? null;
                $cleaned['activity_end'] = $cleaned['periode']['au'] ?? null;
            }

            unset($cleaned['periode']);
        }

        $this->emit('applyAdvancedFilters', $cleaned);
    }

    public function resetFilters()
    {
        $this->activeFilters = [];
        $this->filterValues = [];
        $this->showFilterMenu = false;

        $this->emit('resetAgribusinessTable');
    }

    public function render()
    {
        return view('livewire.agribusiness.advanced-agribusiness-filter');
    }
}
