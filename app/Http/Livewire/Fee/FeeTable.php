<?php

namespace App\Http\Livewire\Fee;

use App\Models\Fee;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

/**
 * ============================================================================
 *  L'HISTORIQUE DES BARÈMES DE FRAIS (permission FRAIS GESTION)
 * ============================================================================
 *
 * Un tableau de données (tri, pagination) bâti sur le même socle que les autres
 * listes de l'application — AdgTable, GuideQuestionTable. Il n'affiche QUE la
 * liste : l'ajout et la modification se font dans un popup (CreateFee), ouvert
 * par le bouton « Nouveau barème » ou par « Éditer » d'une ligne.
 *
 * On voit ici l'HISTORIQUE : le barème en vigueur (pastille verte) et tous les
 * précédents. C'est ce qui permet de répondre à « quels frais affichait-on aux
 * producteurs en janvier ? », question qu'un simple champ modifié sur place ne
 * saurait plus renseigner.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. On reprotège donc CHAQUE action qui écrit
 * (mettre en vigueur, retirer, supprimer) avec la permission (authorizeManager).
 */
class FeeTable extends DataTableComponent
{
    use LivewireAlert;
    use AuthorizesFeeManagement;

    /**
     * - refreshList : émis par le popup après un enregistrement → on re-interroge
     *   la base pour que le nouveau barème apparaisse.
     * - onConfirmed : émis par la boîte de confirmation de suppression.
     */
    protected $listeners = [
        'refreshList' => 'query',
        'onConfirmed' => 'performDelete',
    ];

    // Pas de sélection multiple : les actions sont ligne par ligne.
    public array $bulkActions = [];

    protected string $tableName = 'fees';

    /** Le barème dont on attend la confirmation de suppression (sinon null). */
    public ?string $pendingDeleteId = null;

    public function columns(): array
    {
        return [
            Column::make('Frais Mobile Money', 'fees_mobile_money')
                ->sortable()
                ->format(function ($value) {
                    return number_format((int) $value, 0, ',', ' ') . ' F';
                }),

            Column::make('Frais carte push', 'fees_push')
                ->sortable()
                ->format(function ($value) {
                    return number_format((int) $value, 0, ',', ' ') . ' F';
                }),

            // Le total d'un règlement mixte. Il n'est PAS stocké : il se déduit des
            // deux colonnes précédentes. L'afficher ici évite au gestionnaire de
            // faire l'addition de tête pour vérifier ce que verra le producteur.
            Column::make('Règlement mixte')
                ->format(function ($value, $column, $row) {
                    return number_format($row->feesMixte(), 0, ',', ' ') . ' F';
                }),

            Column::make('Saisi le', 'created_at')
                ->sortable(),

            Column::make('État', 'is_active')
                ->sortable()
                ->format(function ($value, $column, $row) {
                    return view('backend.fee.status-cell', ['row' => $row]);
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.fee.actions', ['row' => $row]);
                }),
        ];
    }

    public function query(): Builder
    {
        $this->authorizeManager();

        // Le plus récent en tête : c'est presque toujours celui qu'on vient de
        // saisir, ou celui en vigueur.
        return Fee::query()->orderByDesc('created_at');
    }

    // ------------------------------------------------------------------------
    // ACTIONS (ligne par ligne)
    // ------------------------------------------------------------------------

    /**
     * Mettre CE barème en vigueur. Celui qui l'était bascule automatiquement en
     * « retiré » — voir Fee::activate(), qui tient la règle « un seul actif ».
     */
    public function activate(string $id): void
    {
        $this->authorizeManager();

        Fee::findOrFail($id)->activate();

        $this->emit('refreshList');

        $this->alert('success', 'Barème mis en vigueur.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }

    /**
     * Retirer le barème en vigueur SANS en mettre un autre.
     *
     * Plus aucun frais n'est alors affiché dans l'application mobile. C'est un
     * choix légitime (on préfère ne rien annoncer plutôt qu'un montant faux), mais
     * il doit être délibéré — d'où l'avertissement.
     */
    public function deactivate(string $id): void
    {
        $this->authorizeManager();

        Fee::findOrFail($id)->deactivate();

        $this->emit('refreshList');

        $this->alert('warning', 'Barème retiré.', [
            'position' => 'top-end',
            'timer' => 4000,
            'toast' => true,
            'text' => "Plus aucun frais n'est affiché dans l'application mobile.",
        ]);
    }

    /**
     * Premier temps : on retient le barème visé et on ouvre la confirmation. La
     * vraie suppression n'a lieu qu'après le « Oui » (onConfirmed).
     */
    public function askDelete(string $id): void
    {
        $this->authorizeManager();

        $this->pendingDeleteId = $id;

        $this->alert('warning', 'Supprimer ce barème ?', [
            'position' => 'center',
            'timer' => null,
            'toast' => false,
            'text' => "Cette action est irréversible et efface une trace de l'historique. Pour retirer un barème sans le perdre, utilisez plutôt « Retirer ».",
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

        Fee::findOrFail($this->pendingDeleteId)->delete();
        $this->pendingDeleteId = null;

        $this->emit('refreshList');

        $this->alert('success', 'Barème supprimé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }
}
