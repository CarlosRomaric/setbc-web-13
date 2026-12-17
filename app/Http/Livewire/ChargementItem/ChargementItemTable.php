<?php

namespace App\Http\Livewire\ChargementItem;

use App\Models\ChargementItem;
use App\Models\Lot;
use App\Tables\BaseTable;
use App\Tables\Column;
use App\Tables\Filter;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Le contenu d'un chargement (sacs chargés).
 *
 * destroySelected() supprimait dans la table `lots` les lignes dont l'id était
 * celui d'un sac coché, sans contrôle de droit et sans bouton : retirée.
 */
class ChargementItemTable extends BaseTable
{
    use LivewireAlert;

    public $referenceChargement;

    /**
     * Le chargement affiché, FIGÉ à l'ouverture de la page.
     *
     * POURQUOI NE PAS RELIRE LA SESSION AU MOMENT DE L'EXPORT.
     *
     * ChargementItemController range l'identifiant dans UNE case de session,
     * partagée par tous les onglets du navigateur. Un utilisateur qui ouvre le
     * chargement A, puis le chargement B dans un second onglet, et revient
     * exporter depuis le premier, recevait le contenu de B sous le nom de A.
     * Lu une fois au montage, l'identifiant reste celui de la page affichée.
     */
    public $chargementId;

    public $lot;

    /** Fixés à l'ouverture : le navigateur ne choisit pas le chargement exporté. */
    protected array $locked = ['chargementId', 'referenceChargement'];

    protected $listeners = [
        'refreshList'   => '$refresh',
        'triggerExport' => 'exportSelected',
    ];

    public function mount()
    {
        $this->lot = new Lot();
        $this->chargementId = session()->get('chargement_id');
    }

    /** Valeurs validées seulement : la fenêtre d'export et son job les reprennent telles quelles. */
    public function exportSelected()
    {
        $queryChargementItem = [
            'start_date' => $this->filterValue('start_date'),
            'end_date' => $this->filterValue('end_date'),
            'year_id' => session()->get('year_purchase_id') ?? session()->get('year_id'),
            'userId' => auth()->id(),
            'chargement_id' => $this->chargementId,
        ];

        $this->emit('openModal', 'chargement-item.chargement-item-excel', ['queryChargementItem' => $queryChargementItem, 'referenceChargement' => $this->referenceChargement]);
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
            Column::make('Quantité chargée (kg)', 'weight'),
            Column::make('Producteur')
                ->format(fn ($value, $column, $row) => view('backend.chargement.producteur', compact('row'))),
            Column::make('scelle')
                ->format(fn ($value, $column, $row) => optional($row->sealed)->code),
            Column::make('Magasinier')
                ->format(fn ($value, $column, $row) => $row->user->firstname.' '.$row->user->lastname),
            Column::make('Delegue')
                ->format(function ($value, $column, $row) {
                    $delegue = optional(optional(optional(optional($row->sealed)->purchaseItem)->first())->purchase)->user;

                    return $delegue ? $delegue->lastname.' '.$delegue->firstname : '';
                }),
            Column::make('Date')
                ->format(fn ($value, $column, $row) => date('d-m-Y', strtotime($row->created_at))),
        ];
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $nom = fn (Builder $q) => $q->where('lastname', 'like', $like)->orWhere('firstname', 'like', $like);

        $query->where(fn (Builder $group) => $group
            ->where('weight', 'like', $like)
            ->orWhereHas('sealed', fn (Builder $q) => $q->where('code', 'like', $like))
            ->orWhereHas('user', $nom)
            ->orWhereHas('sealed.purchaseItem.purchase.farmer', $nom)
            ->orWhereHas('sealed.purchaseItem.purchase.user', $nom));
    }

    protected function query(): Builder
    {
        return ChargementItem::query()
            ->with('sealed', 'user')
            ->where('chargement_id', '=', $this->chargementId)
            ->whereHas('user', fn (Builder $q) => $q->where('agribusiness_id', '=', auth()->user()->agribusiness_id));
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }

    public function revertDate($date)
    {
        return implode('-', array_reverse(explode('-', $date)));
    }
}
