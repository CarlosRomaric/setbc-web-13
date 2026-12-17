<?php

namespace App\Http\Livewire\DepotVente;

use App\Actions\GetSelectedYear;
use App\Models\Depotvente;
use App\Models\Speculation;
use App\Models\Year;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les dépôts-ventes à régler de la coopérative.
 *
 * Repris sur App\Tables\BaseTable : les montants, quantités et statuts sortent
 * par des vues qui échappent (plus de backend.actions.html).
 */
class DepotventeTable extends BaseTable
{
    use LivewireAlert;

    public $year;
    public $year_id;

    protected array $locked = ['year', 'year_id'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    public function mount()
    {
        $this->year = (new GetSelectedYear())->run();
    }

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryDepotVente = [
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
        ];

        $this->emit('openModal', 'depot-vente.depot-vente-excel', ['queryDepotVente' => $queryDepotVente]);
    }

    protected function filters(): array
    {
        return [
            Filter::date('start_date', 'Date de début')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '>=', $date)),
            Filter::date('end_date', 'Date de fin')
                ->apply(fn (Builder $query, $date) => $query->whereDate('created_at', '<=', $date)),
        ];
    }

    protected function columns(): array
    {
        return [
            Column::make('Date de Transaction')
                ->format(fn ($value, $column, $row) => format_date_two_lines(optional($row->purchase)->created_at)),
            Column::make('Réference', 'farmer_id')
                ->format(fn ($value, $column, $row) => optional($row->purchase)->reference)
                ->sortable()
                ->addClass('ar'),
            Column::make('producteur/contact', 'farmer_id')
                ->format(fn ($value, $column, $row) => view('backend.depot-vente.fullname', compact('row')))
                ->addClass('ap'),
            Column::make('Montant à régler (FCFA)', 'purchase_id')
                ->format(fn ($value, $column, $row) => format_amount(optional($row->purchase)->purchaseItems?->sum('amount') ?? 0))
                ->addClass('am'),
            Column::make('Quantité achetée (Kg)')
                ->format(fn ($value, $column, $row) => optional($row->purchase)->purchaseItems?->sum('weight') ?? 0),
            Column::make('Statut du paiement', 'status')
                ->format(fn ($value, $column, $row) => $row->status == '1' ? 'Paiement effectué' : 'Paiement non effectué')
                ->addClass('as'),
            Column::make('Date d\'echeance', 'due_date')
                ->format(fn ($value, $column, $row) => view('backend.depot-vente.due_date', compact('row')))
                ->addClass('ad')
                ->sortable(),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = 'Payer';
                    $nameTwo = 'Consulter';
                    $nameThree = 'Réclamation';
                    $linkOne = '';
                    $linkTwo = $row->purchase ? route('backend.purchases.show', $row->purchase->id) : '';

                    return view('backend.depot-vente.actions', compact('nameOne', 'nameTwo', 'nameThree', 'linkTwo', 'linkOne', 'row'));
                })
                ->addClass('aa'),
        ];
    }

    public function paiementDepotVente()
    {
        $this->emit('payerClick');
    }

    /**
     * ========================================================================
     *  LA RECHERCHE DE L'ÉCRAN « DÉPÔT VENTE »
     * ========================================================================
     *
     * Un seul champ, qui cherche à la fois dans le producteur (nom, prénom,
     * civilité, téléphone) et dans la référence de l'achat.
     *
     * ------------------------------------------------------------------------
     *  ⚠️ TOUT LE BLOC VIT DANS UN GROUPE, ET CE N'EST PAS COSMÉTIQUE
     * ------------------------------------------------------------------------
     *
     * En SQL, le ET lie plus fort que le OU. Sans le « where(function … ) » qui
     * entoure tout, le dernier « orWhereHas » se détachait du reste :
     *
     *     ... AND agribusiness_id = 12 AND EXISTS(producteur) OR EXISTS(reference)
     *
     * se lit par la base comme :
     *
     *     ( ... AND agribusiness_id = 12 AND EXISTS(producteur) ) OR EXISTS(reference)
     *
     * Autrement dit : dès qu'une référence d'achat correspondait au terme saisi,
     * la ligne remontait SANS le filtre de coopérative, SANS le filtre de
     * campagne et SANS « status = 0 ». Un utilisateur d'une coopérative pouvait
     * ainsi voir les dépôts-ventes d'une AUTRE coopérative en tapant une
     * référence — sans aucune erreur à l'écran pour le signaler. Le groupe
     * referme cette porte.
     *
     * ------------------------------------------------------------------------
     *  LE NUMÉRO DE TÉLÉPHONE EST COMPARÉ SANS SÉPARATEUR
     * ------------------------------------------------------------------------
     *
     * En base, un numéro est stocké en chiffres collés (« 0576919999 »). Mais on
     * le lit et on le dicte par paires — et c'est d'ailleurs ainsi que l'écran
     * l'affiche, via format_phone(). Un utilisateur qui recopie ce qu'il voit
     * tape donc « 05 76 91 99 99 », et l'ancienne recherche ne trouvait RIEN :
     * les espaces partaient dans le LIKE tels quels.
     *
     * On retire donc tout ce qui n'est pas un chiffre du terme saisi avant de
     * comparer. Le « +225 » et les tirets sont couverts par la même règle.
     *
     * ⚠️ Le terme d'origine est conservé pour les autres colonnes : normaliser
     * la recherche entière casserait « KOUAME YAO ».
     *
     * Quand le terme ne contient aucun chiffre (une recherche par nom), la
     * clause téléphone est simplement ABSENTE — et non comparée à une chaîne
     * vide, qui correspondrait à tous les numéros.
     */
    private function appliquerRecherche(Builder $query, $recherche): void
    {
        $telephone = preg_replace('/[^0-9]/', '', $recherche);

        $query->where(function (Builder $groupe) use ($recherche, $telephone) {
            $groupe->whereHas('farmer', function (Builder $q) use ($recherche, $telephone) {
                $q->where('lastname', 'like', $this->like($recherche))
                    ->orWhere('firstname', 'like', $this->like($recherche))
                    ->orWhere('civility', 'like', $this->like($recherche));

                if ($telephone !== '') {
                    $q->orWhere('phone', 'like', '%' . $telephone . '%');
                }
            });

            $groupe->orWhereHas('purchase', function (Builder $q) use ($recherche) {
                $q->where('reference', 'like', $this->like($recherche));
            });
        });
    }

    /** La recherche vit dans query() (voir appliquerRecherche) : rien à ajouter ici. */
    protected function applySearch(Builder $query, string $like): void
    {
    }

    /**
     * Publique : DepotventeSearchTest lit la requête de l'écran, recherche
     * comprise. Les dates sont appliquées par builder(), pas ici.
     */
    public function query(): Builder
    {
        $speculationId = session()->get('speculation_id');

        if (is_null($speculationId)) {
            $speculationId = optional(Speculation::where('speculation_name', 'Cacao')->first())->id;
        }

        $query = Depotvente::query()
            ->where('status', 0)
            ->with('farmer', 'agribusiness', 'purchase.purchaseItems')
            ->where('agribusiness_id', '=', optional(optional(session()->get('currentUser'))->agribusiness)->id);

        if ($speculationId !== 'tout') {
            $campagnes = Year::where('speculation_id', $speculationId)->pluck('id')->toArray();
            $query->whereHas('purchase', fn (Builder $q) => $q->whereIn('year_id', $campagnes));
        } else {
            $query->whereHas('purchase');
        }

        $terme = $this->searchTerm();
        if ($terme !== '') {
            $this->appliquerRecherche($query, $terme);
        }

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->latest('created_at');
    }
}
