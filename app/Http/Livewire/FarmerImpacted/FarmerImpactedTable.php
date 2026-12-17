<?php

namespace App\Http\Livewire\FarmerImpacted;

use App\Actions\GetSelectedYear;
use App\Models\Farmer;
use App\Models\Purchase;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * ============================================================================
 *  LES PRODUCTEURS AYANT ACHETÉ SUR LA CAMPAGNE (« Producteurs actifs »)
 * ============================================================================
 *
 * Un producteur apparaît ici dès lors qu'il a fait AU MOINS UN ACHAT sur la
 * campagne consultée. C'est toute la définition de l'écran, et c'est elle qui
 * était fausse.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ L'ÉCRAN NE REGARDAIT PAS LA CAMPAGNE, MAIS UNE FENÊTRE DE DATES
 * ----------------------------------------------------------------------------
 *
 * L'ancienne requête retenait les achats dont le « created_at » tombait entre
 * le début de la campagne et AUJOURD'HUI :
 *
 *     Purchase::whereBetween('created_at', [$year->year_start_at, date('Y-m-d')])
 *
 * Trois conséquences, toutes silencieuses :
 *
 *   1. ⚠️ DES PRODUCTEURS QUI N'ONT PAS ACHETÉ SUR LA CAMPAGNE. La borne haute
 *      est le jour même, pas la fin de campagne : tout achat d'une AUTRE
 *      campagne tombant dans l'intervalle faisait entrer son producteur. Mesuré
 *      en local sur une campagne : 41 producteurs affichés pour 25 réels.
 *      Consulter une campagne ancienne élargissait la fenêtre à toutes les
 *      campagnes suivantes.
 *
 *   2. ⚠️ LES ACHATS DU JOUR ÉTAIENT EXCLUS. « date('Y-m-d') » vaut MINUIT une
 *      fois comparé à un datetime. Un producteur dont le seul achat est celui
 *      du jour n'apparaissait pas — et le created_at venu du mobile, précis à la
 *      minute, ne tombe jamais pile à 00:00:00.
 *
 *   3. La colonne « purchases.year_id » existe, et porte même un index dédié.
 *      La campagne était donc approximée alors qu'elle était écrite noir sur
 *      blanc, à côté.
 *
 * Le rattachement à la campagne est désormais lu, pas deviné.
 */
class FarmerImpactedTable extends BaseTable
{
    use LivewireAlert;

    public $year;

    /** La campagne est choisie côté serveur (en-tête), jamais par le navigateur. */
    protected array $locked = ['year'];

    protected $listeners = ['refreshList' => '$refresh'];

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    /**
     * Les dates bornent LA DATE D'ACHAT : elles s'appliquent dans la
     * sous-requête des achats (query()), pas sur la table des producteurs.
     */
    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')->handledInQuery(),
            Filter::date('end_date', 'Date de fin')->handledInQuery(),
        ];
    }

    /**
     * La campagne consultée, celle que l'utilisateur a choisie dans l'en-tête.
     *
     * Mise en cache sur la propriété pour que l'export retrouve la même que la
     * liste : exporter une autre campagne que celle affichée serait pire qu'une
     * erreur, ce serait une erreur invisible.
     */
    private function campagne()
    {
        if (! $this->year) {
            $this->year = (new GetSelectedYear())->run();
        }

        return $this->year;
    }

    /**
     * L'export reçoit EXACTEMENT ce que l'écran montre.
     *
     * ⚠️ Il ne recevait auparavant que l'utilisateur et la campagne : ni la
     * recherche, ni la période, ni les lignes cochées. « Exporter en EXCEL » est
     * pourtant une action de masse sur SÉLECTION — on croyait exporter les
     * quelques lignes cochées, on exportait tout le périmètre.
     */
    public function exportSelected()
    {
        $this->emit('openModal', 'farmer-impacted.farmer-impacted-excel', [
            'queryFarmerImpacted' => [
                'userId' => auth()->user()->id,
                'user_type' => auth()->user()->type,
                'yearId' => $this->campagne()->id,
                'search' => $this->searchTerm() ?: null,
                'start_date' => $this->filterValue('start_date'),
                'end_date' => $this->filterValue('end_date'),
                'selected' => $this->selectedKeys(),
            ],
        ]);
    }

    protected function columns(): array
    {
        $colonnes = [
            /**
             * ⚠️ LA DATE DU DERNIER ACHAT, PAS CELLE DE L'INSCRIPTION.
             *
             * Cette colonne affichait « farmers.created_at » sous un intitulé
             * « Date » qui ne disait pas laquelle : sur un écran qui liste des
             * producteurs À CAUSE de leurs achats, on lisait la date de création
             * de leur fiche — parfois plusieurs campagnes plus tôt.
             */
            Column::make('Dernier achat')
                ->format(function ($value, $column, $row) {
                    return $row->dernier_achat_at
                        ? date('d-m-Y', strtotime($row->dernier_achat_at))
                        : '';
                }),

            Column::make('Matricule', 'identifier'),

            Column::make('Nom et prénoms', 'lastname')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.fullname', compact('row'));
                }),

            Column::make('Contact', 'phone')
                ->format(function ($value, $column, $row) {
                    return $row->phone ? implode(' ', str_split($row->phone, 2)) : '';
                }),

            Column::make('Délégation')
                ->format(function ($value, $column, $row) {
                    return view('backend.farmer.department', compact('row'));
                }),

            Column::make('Localité', 'residence')
                ->sortable(fn (Builder $query, string $direction) => $query->orderBy('farmers.residence', $direction)),
        ];

        // Une coopérative ne voit que ses propres producteurs : lui montrer une
        // colonne « Coopérative » qui répète toujours la même valeur n'apprend
        // rien et mange de la largeur.
        if (! in_array(auth()->user()->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $colonnes[] = Column::make('Cooperative')
                ->format(function ($value, $column, $row) {
                    return $row->agribusiness->name ?? 'N/A';
                });
        }

        $colonnes[] = Column::make('Actions', 'id')
            ->format(function ($value, $column, $row) {
                // La vue ne lit que « nameFive » et « row » : tout le reste est
                // protégé par isset(). Les neuf variables vides que l'on passait
                // ici ne servaient à rien.
                $nameFive = 'Visualiser';

                return view('backend.farmer.actions', compact('nameFive', 'row'));
            });

        return $colonnes;
    }

    /**
     * Publique : les tests lisent la requête telle que l'écran la construit
     * (campagne, périmètre, période), sans la recherche.
     */
    public function query(): Builder
    {
        $user = auth()->user();
        $campagne = $this->campagne();

        /**
         * ⚠️ LE CŒUR DE L'ÉCRAN : les producteurs ayant acheté SUR LA CAMPAGNE.
         *
         * La période choisie dans les filtres borne LA DATE D'ACHAT, et non la
         * date d'inscription du producteur. C'est la seule lecture qui a un sens
         * ici : on cherche qui a vendu pendant ces jours-là.
         *
         * whereDate() compare des jours entiers, donc la borne haute inclut
         * toute la journée — l'ancienne borne, elle, s'arrêtait à minuit et
         * amputait le dernier jour.
         */
        $achatsDeLaCampagne = Purchase::query()
            ->select('farmer_id')
            ->where('year_id', $campagne->id)
            ->when($this->filterValue('start_date'), function ($query, $debut) {
                $query->whereDate('created_at', '>=', $debut);
            })
            ->when($this->filterValue('end_date'), function ($query, $fin) {
                $query->whereDate('created_at', '<=', $fin);
            })
            ->distinct();

        // La date du dernier achat DE LA CAMPAGNE, remontée pour la colonne.
        $dernierAchat = Purchase::query()
            ->selectRaw('MAX(created_at)')
            ->whereColumn('purchases.farmer_id', 'farmers.id')
            ->where('purchases.year_id', $campagne->id);

        $baseQuery = Farmer::query()
            ->with(['agribusiness'])
            ->leftJoin('delegations', 'farmers.delegation', '=', 'delegations.delegation_name')
            ->whereIn('farmers.id', $achatsDeLaCampagne)
            ->select([
                'farmers.*',
                'delegations.delegation_name as delegation_name',
            ])
            ->selectSub($dernierAchat, 'dernier_achat_at');

        if ($user->type == 'DELEGATION') {
            $baseQuery->whereHas('agribusiness', function ($query) use ($user) {
                $query->where('delegation_id', $user->delegation_id);
            });
        } elseif (in_array($user->type, ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'])) {
            $baseQuery->where('agribusiness_id', $user->agribusiness_id);
        }

        /**
         * ⚠️ LA RECHERCHE EST INDÉPENDANTE DES DATES.
         *
         * Les deux filtres de date étaient imbriqués DANS la closure de la
         * recherche : sans terme saisi, poser une période ne faisait
         * strictement rien, et l'écran répondait comme si de rien n'était.
         * Ils sont désormais appliqués à la sous-requête des achats, quoi qu'il
         * arrive.
         */
        return $baseQuery;
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('farmers.identifier', 'like', $like)
            ->orWhere('farmers.phone', 'like', $like)
            ->orWhere('farmers.lastname', 'like', $like)
            ->orWhere('farmers.firstname', 'like', $like)
            ->orWhere('farmers.residence', 'like', $like)
            ->orWhere('delegations.delegation_name', 'like', $like));
    }

    /**
     * ⚠️ QUALIFIÉ. « delegations » porte aussi un created_at : sans le
     * préfixe, la colonne est ambiguë pour le moteur.
     */
    protected function defaultSort(Builder $query): void
    {
        $query->orderBy('farmers.created_at', 'desc');
    }
}
