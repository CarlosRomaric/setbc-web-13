<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Delegation;
use App\Models\Departement;
use App\Support\CampagnePeriode;
use Livewire\Component;

/**
 * ============================================================================
 *  LA RECHERCHE MULTICRITÈRE DES PRODUCTEURS
 * ============================================================================
 *
 * Le pendant, pour la liste des producteurs, de ce que Purchase\AdvancedPurchaseFilter
 * fait pour les achats : on choisit jusqu'à 4 critères dans un menu, on les
 * renseigne, on valide — et la table se met à jour.
 *
 * ⚠️ **NE PAS CONFONDRE AVEC `Farmer\AdvancedPurchaseFilter`**, qui vit dans le
 * même dossier. Celui-là filtre les ACHATS d'UN producteur, sur sa fiche détail
 * (`backend/farmer/show.blade.php`). Celui-ci filtre la LISTE des producteurs.
 * Deux écrans différents, deux composants différents.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DES CRITÈRES NOMMÉS PLUTÔT QU'UNE SEULE CASE DE RECHERCHE
 * ----------------------------------------------------------------------------
 *
 * Il y a **plus d'un million de producteurs en production**. Une case unique
 * oblige la base à tenter le terme sur toutes les colonnes à la fois ; un critère
 * nommé ne vise qu'une colonne, celle que l'utilisateur avait en tête. C'est plus
 * rapide à exécuter, et surtout plus prévisible pour celui qui cherche.
 *
 * Ce composant ne filtre RIEN lui-même : il rassemble des valeurs et les émet.
 * C'est FarmerTable qui décide de ce qu'elles veulent dire — et qui, seul, sait
 * garder le cloisonnement (une coopérative ne voit que ses producteurs).
 */
class AdvancedFarmerFilter extends Component
{
    public $activeFilters = [];
    public $filterValues = [];
    public $showFilterMenu = false;

    /**
     * Les critères proposés. La CLÉ est ce que FarmerTable reconnaîtra ; ajouter
     * une entrée ici sans l'y traiter ne produit rien (le filtre sera ignoré, pas
     * une erreur).
     */
    public $availableFilters = [
        'matricule'   => 'Matricule',
        'nom'         => 'Nom du producteur',
        'prenom'      => 'Prénom du producteur',
        'telephone'   => 'Téléphone producteur',
        'delegation'  => 'Délégation régionale',
        'departement' => 'Département',
        'campagne'    => 'Campagne',
        'periode'     => "Période d'activité",
    ];

    /**
     * ============================================================================
     *  LA DÉLÉGATION COMMANDE LA LISTE DES DÉPARTEMENTS
     * ============================================================================
     *
     * « Délégation régionale » est placée AVANT « Département » dans le menu, et
     * ce n'est pas un détail d'affichage : choisir la délégation d'abord réduit
     * la liste des départements à ceux qui lui appartiennent. Sans elle, les 81
     * départements du pays sont proposés.
     *
     * ⚠️ LA CASCADE N'EST PAS UN FILTRE. Choisir une délégation SANS choisir de
     * département restreint quand même la liste des producteurs — à tous les
     * départements de cette délégation. Les deux critères s'ajoutent en ET, comme
     * les autres.
     *
     * ⚠️ TOUS LES CRITÈRES NE SONT PAS PROPOSÉS À TOUT LE MONDE : voir
     * criteresProposes(), qui retire la délégation aux profils qui n'en voient
     * qu'une — elle ne leur proposerait que la leur.
     */

    /**
     * ============================================================================
     *  DEUX CRITÈRES NE SE SAISISSENT PAS AU CLAVIER
     * ============================================================================
     *
     * « Campagne » est une liste déroulante, « Période d'activité » une paire de
     * dates dans une même carte ; tous les autres sont du texte libre. La vue
     * branche sur ces deux clés, et rend du texte pour tout le reste.
     *
     * ⚠️ LA PÉRIODE COMPTE POUR UN SEUL CRITÈRE, pas deux. Ses deux dates
     * partagent la même carte : les séparer atteindrait le plafond de quatre
     * avec une campagne et un nom, alors que c'est précisément le matricule et
     * le nom qu'on vient chercher ici.
     *
     * ⚠️ ELLE EST AUSSI LA SEULE VALEUR INITIALISÉE EN TABLEAU — voir
     * addFilter(). Une chaîne vide ne donnerait nulle part où écrire à
     * « filterValues.periode.du ».
     */

    protected $listeners = [
        'resetAdvancedFilters' => 'resetFilters',
    ];

    /**
     * ============================================================================
     *  LA PÉRIODE EST SUBORDONNÉE À LA CAMPAGNE
     * ============================================================================
     *
     * Règle arrêtée avec le tech lead : on ne choisit une période QUE si l'on a
     * d'abord choisi la campagne comme critère.
     *
     * Ce n'est pas une contrainte d'écran, c'est le sens même de la période.
     * « Du 01/01/2024 au 01/06/2024 » ne veut rien dire tant qu'on n'a pas dit
     * DANS QUOI on cherche : la même fenêtre ne désigne pas les mêmes achats
     * selon la campagne, et une campagne peut parfaitement ne pas la recouvrir.
     *
     * ⚠️ LE CONTRÔLE EST AUSSI CÔTÉ SERVEUR — voir applyFilters(). Masquer
     * l'entrée dans le menu est un confort ; une requête Livewire se forge à la
     * main, et ce qui garde une règle, c'est toujours le serveur.
     */
    public function periodeEstOuverte(): bool
    {
        return in_array('campagne', $this->activeFilters, true);
    }

    /** Quatre critères au maximum : au-delà, l'écran devient illisible. */
    public function addFilter($filterKey)
    {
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

    public function removeFilter($filterKey)
    {
        $this->activeFilters = array_diff($this->activeFilters, [$filterKey]);
        unset($this->filterValues[$filterKey]);

        // ⚠️ RETIRER LA CAMPAGNE EMPORTE LA PÉRIODE. La laisser seule rendrait
        // une carte de dates qui ne serait plus appliquée — le pire des états,
        // puisque l'écran continuerait d'afficher un critère sans effet.
        if ($filterKey === 'campagne') {
            $this->activeFilters = array_diff($this->activeFilters, ['periode']);
            unset($this->filterValues['periode']);
        }

        // array_diff conserve les clés : sans cette remise à plat, activeFilters
        // devient un tableau troué que Livewire sérialise en objet, et la vue
        // n'itère plus dessus comme sur une liste.
        $this->activeFilters = array_values($this->activeFilters);
    }

    /**
     * Le catalogue, débarrassé de ce qui n'a pas de sens pour cet utilisateur.
     *
     * ⚠️ **LE CONSEIL DOIT AVOIR LE FILTRE DE DÉLÉGATION.** C'est un profil
     * NATIONAL : il voit toutes les délégations, et se range avec l'administrateur,
     * le développeur et l'agent Panelys. Le profil borné à UNE délégation, c'est
     * DELEGATION. Les deux se ressemblent dans le code et n'ont pas le même
     * périmètre — ne pas « harmoniser » les deux branches.
     *
     * @return array<string, string>
     */
    public function criteresProposes(): array
    {
        $criteres = $this->availableFilters;

        if (! $this->voitToutesLesDelegations()) {
            unset($criteres['delegation']);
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
     * Les délégations régionales proposées.
     *
     * @return array<string, string>
     */
    public function optionsDelegations(): array
    {
        $delegations = Delegation::orderBy('delegation_name')
            ->pluck('delegation_name', 'id')
            ->all();

        return ['' => 'Toutes les délégations'] + $delegations;
    }

    /**
     * ============================================================================
     *  LES DÉPARTEMENTS PROPOSÉS — DEPUIS LA TABLE, PAS DEPUIS LES PRODUCTEURS
     * ============================================================================
     *
     * La liste vient de « departements », le référentiel. Deux raisons :
     *
     *   1. elle est stable — un département sans producteur reste proposable, et
     *      une liste qui change au gré des données déroute ;
     *   2. c'est elle qui porte le rattachement à la délégation, donc la cascade.
     *
     * ⚠️ LE FILTRE, LUI, PORTE SUR UN NOM. « farmers.departement » recopie le
     * libellé du département, il ne le référence pas : la clé de l'option vaut
     * donc le libellé lui-même, et non l'identifiant de la ligne.
     *
     * @return array<string, string>
     */
    public function optionsDepartements(): array
    {
        $delegation = $this->delegationRetenue();

        $noms = $delegation
            ? Departement::nomsDeLaDelegation($delegation)
            : Departement::tousLesNoms();

        return ['' => 'Tous les départements'] + array_combine($noms, $noms);
    }

    /**
     * La délégation qui commande la cascade : celle du critère si l'utilisateur
     * en a choisi une, sinon la sienne.
     *
     * ⚠️ LE REPLI SUR LA SESSION N'EST PAS DÉCORATIF. Un profil DELEGATION n'a
     * pas le critère — il ne lui proposerait que la sienne — mais sa liste de
     * départements doit malgré tout se borner à sa délégation, sinon l'écran lui
     * propose 81 départements dont il ne verra jamais les producteurs.
     */
    private function delegationRetenue()
    {
        $choisie = $this->filterValues['delegation'] ?? null;

        if (! empty($choisie)) {
            return $choisie;
        }

        $user = auth()->user();

        if ($user && ! $this->voitToutesLesDelegations() && $user->delegation_id) {
            return $user->delegation_id;
        }

        return session()->get('delegation_id');
    }

    /**
     * ⚠️ CHANGER DE DÉLÉGATION INVALIDE LE DÉPARTEMENT DÉJÀ CHOISI.
     *
     * Sans cela, on garde à l'écran un département qui n'appartient plus à la
     * délégation retenue : la liste déroulante n'affiche plus cette valeur, mais
     * elle reste dans filterValues et part au filtrage. L'utilisateur voit donc
     * « Tous les départements » et reçoit les producteurs d'un seul — sans que
     * rien ne le signale.
     */
    public function updated($name)
    {
        if ($name !== 'filterValues.delegation') {
            return;
        }

        $departement = $this->filterValues['departement'] ?? null;

        if (empty($departement)) {
            return;
        }

        if (! array_key_exists($departement, $this->optionsDepartements())) {
            $this->filterValues['departement'] = '';
        }
    }

    /**
     * Les campagnes proposées.
     *
     * ⚠️ L'option VIDE porte le nom de la campagne réellement appliquée par
     * défaut, et non un « — choisir — » muet : sans ce libellé, l'utilisateur ne
     * saurait pas sur quelle campagne il lit sa liste. Ce commentaire vient de
     * FarmerTable, d'où la méthode a été déplacée — la remarque valait pour la
     * liste déroulante du tableau, elle vaut toujours ici.
     *
     * @return array<string, string>
     */
    public function optionsCampagnes(): array
    {
        $campagne = CampagnePeriode::pour(session()->get('year_id'))->campagne();

        $options = [
            '' => $campagne ? $campagne->name . ' (par défaut)' : 'Campagne en cours',
            FarmerTable::TOUTES_CAMPAGNES => 'Toutes les campagnes',
        ];

        return $options + CampagnePeriode::options();
    }

    public function applyFilters()
    {
        $cleaned = $this->filterValues;

        // Le téléphone est saisi avec des espaces, des tirets, parfois un
        // indicatif : on ne garde que les chiffres, sinon « 07 00 00 » ne
        // retrouverait jamais « 0700000001 » stocké sans séparateur.
        if (isset($cleaned['telephone'])) {
            $cleaned['telephone'] = preg_replace('/[^0-9]/', '', $cleaned['telephone']);
        }

        /**
         * ⚠️ TRADUCTION VERS LES CLÉS QUE FarmerTable::periode() LIT.
         *
         * L'écran parle de « campagne » et de « période » ; le tableau, lui,
         * attend year_id, activity_start et activity_end — les noms qu'avaient
         * ces filtres du temps où ils vivaient dans le menu déroulant du socle.
         *
         * Les renommer d'un seul côté ne lève RIEN : le critère est simplement
         * ignoré, et l'écran montre un périmètre plus large que celui demandé,
         * sans le dire.
         *
         * Un critère NON AJOUTÉ n'émet aucune clé, et c'est ce qui fait retomber
         * le tableau sur la campagne de la session — le comportement par défaut
         * attendu par le Conseil.
         */
        if (array_key_exists('campagne', $cleaned)) {
            $cleaned['year_id'] = $cleaned['campagne'];
            unset($cleaned['campagne']);
        }

        if (array_key_exists('periode', $cleaned)) {
            // ⚠️ DERNIER REMPART. Le menu n'ouvre la période qu'avec une campagne,
            // mais une requête Livewire se forge à la main. Émettre des dates
            // sans campagne produirait un filtre que personne n'a choisi.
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
        $this->activeFilters  = [];
        $this->filterValues   = [];
        // Vider activeFilters suffit : un critère retiré n'émet plus rien, et le
        // tableau retombe sur la campagne de la session — l'écran tel qu'on l'a
        // trouvé en arrivant.
        $this->showFilterMenu = false;

        $this->emit('resetFarmerTable');
    }

    public function render()
    {
        return view('livewire.farmer.advanced-farmer-filter');
    }
}
