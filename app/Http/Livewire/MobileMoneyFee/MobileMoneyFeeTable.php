<?php

namespace App\Http\Livewire\MobileMoneyFee;

use App\Models\MobileMoneyFee;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

/**
 * ============================================================================
 *  LA GRILLE DES FRAIS MOBILE MONEY (permission FRAIS MOBILE MONEY GESTION)
 * ============================================================================
 *
 * Un tableau de données (recherche, filtre, tri, pagination) bâti sur le même
 * socle que les autres listes de l'application — AdgTable, GuideQuestionTable. Il
 * n'affiche QUE la liste : l'ajout et la modification se font dans un popup
 * (CreateMobileMoneyFee), ouvert par le bouton « Ajouter une règle » ou par
 * « Éditer » d'une ligne.
 *
 * Les lignes sont triées comme on lit une grille tarifaire : par opérateur, puis
 * par tranche de montant croissante.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. On reprotège donc CHAQUE action qui écrit
 * (basculer l'état, supprimer) avec la permission (authorizeManager).
 */
class MobileMoneyFeeTable extends DataTableComponent
{
    use LivewireAlert;
    use AuthorizesMobileMoneyFeeManagement;

    /**
     * - refreshList : émis par le popup après un enregistrement → on re-interroge
     *   la base pour que la nouvelle règle (ou la modification) apparaisse.
     * - onConfirmed : émis par la boîte de confirmation de suppression.
     */
    protected $listeners = [
        'refreshList' => 'query',
        'onConfirmed' => 'performDelete',
    ];

    // Pas de sélection multiple : les actions sont ligne par ligne.
    public array $bulkActions = [];

    protected string $tableName = 'mobile_money_fees';

    /** La règle dont on attend la confirmation de suppression (sinon null). */
    public ?string $pendingDeleteId = null;

    /**
     * Un filtre par opérateur. Sur une grille qui compte plusieurs tranches par
     * opérateur, c'est vite le seul moyen de vérifier une grille complète d'un
     * coup d'œil (« montre-moi tout Orange »).
     */
    public function filters(): array
    {
        $options = ['' => 'Tous les opérateurs'] + config('mobile-money.operators', []);

        return [
            'operator' => Filter::make('Opérateur')->select($options),
        ];
    }

    public function columns(): array
    {
        $operators = config('mobile-money.operators', []);

        return [
            Column::make('Opérateur', 'operator')
                ->sortable()
                ->format(function ($value, $column, $row) use ($operators) {
                    // operator NULL = la règle générale, qui sert de repli pour
                    // tous les opérateurs. On l'écrit en toutes lettres, sinon la
                    // cellule vide se lit comme une donnée manquante.
                    return $value === null ? 'Tous' : ($operators[$value] ?? $value);
                }),

            Column::make('Tranche de montant', 'min_amount')
                ->sortable()
                ->format(function ($value, $column, $row) {
                    return $row->range_label;
                }),

            Column::make('Frais')
                ->format(function ($value, $column, $row) {
                    return $row->formula_label;
                }),

            Column::make('Libellé mobile', 'label'),

            Column::make('État', 'is_active')
                ->sortable()
                ->format(function ($value, $column, $row) {
                    return view('backend.mobile-money-fee.status-cell', ['row' => $row]);
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.mobile-money-fee.actions', ['row' => $row]);
                }),
        ];
    }

    public function query(): Builder
    {
        $this->authorizeManager();

        return MobileMoneyFee::query()
            ->ordered()
            ->when($this->getFilter('operator'), function ($query, $operator) {
                $query->where('operator', '=', $operator);
            })
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where(function ($sub) use ($search) {
                    $sub->where('label', 'like', '%' . $search . '%')
                        ->orWhere('operator', 'like', '%' . $search . '%');
                });
            });
    }

    // ------------------------------------------------------------------------
    // ACTIONS (ligne par ligne)
    // ------------------------------------------------------------------------

    /** Basculer active ↔ désactivée. */
    public function toggleActive(string $id): void
    {
        $this->authorizeManager();

        $fee = MobileMoneyFee::findOrFail($id);
        $fee->update(['is_active' => ! $fee->is_active]);

        // Le modèle vide le cache de la grille tout seul à l'enregistrement :
        // l'application mobile verra le changement dès sa prochaine synchro.
        $this->emit('refreshList');
    }

    /**
     * Premier temps : on retient la règle visée et on ouvre la confirmation. La
     * vraie suppression n'a lieu qu'après le « Oui » (onConfirmed).
     */
    public function askDelete(string $id): void
    {
        $this->authorizeManager();

        $this->pendingDeleteId = $id;

        $this->alert('warning', 'Supprimer cette règle de frais ?', [
            'position' => 'center',
            'timer' => null,
            'toast' => false,
            'text' => "Cette action est irréversible. Pour retirer la règle sans la perdre, désactivez-la plutôt.",
            'showConfirmButton' => true,
            'confirmButtonText' => 'Oui, supprimer',
            'confirmButtonColor' => '#EF4444',
            'showCancelButton' => true,
            'cancelButtonText' => 'Annuler',
            'allowOutsideClick' => false,
            'onConfirmed' => 'onConfirmed',
        ]);
    }

    /** Second temps : la suppression réelle, une fois la confirmation reçue. */
    public function performDelete(): void
    {
        $this->authorizeManager();

        if (! $this->pendingDeleteId) {
            return;
        }

        MobileMoneyFee::findOrFail($this->pendingDeleteId)->delete();
        $this->pendingDeleteId = null;

        $this->emit('refreshList');

        $this->alert('success', 'Règle supprimée.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }
}
