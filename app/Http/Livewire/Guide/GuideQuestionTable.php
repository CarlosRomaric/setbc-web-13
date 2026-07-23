<?php

namespace App\Http\Livewire\Guide;

use App\Models\GuideQuestion;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\DataTableComponent;

/**
 * ============================================================================
 *  LA LISTE DES QUESTIONS DU GUIDE (permission GUIDE GESTION)
 * ============================================================================
 *
 * Un tableau de données (recherche, tri, pagination) bâti sur le même socle que
 * les autres listes de l'application — DelegueTable, par exemple. Il n'affiche
 * QUE la liste : l'ajout et l'édition se font dans un popup (CreateGuideQuestion),
 * ouvert par le bouton « Ajouter une question » ou par « Éditer » d'une ligne.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. On reprotège donc CHAQUE action qui écrit
 * (basculer l'état, supprimer) avec la permission GUIDE GESTION (authorizeManager).
 */
class GuideQuestionTable extends DataTableComponent
{
    use LivewireAlert;
    use AuthorizesGuideManagement;

    /**
     * - refreshList : émis par le popup après un enregistrement → on re-interroge
     *   la base pour que la nouvelle question (ou la modification) apparaisse.
     * - onConfirmed : émis par la boîte de confirmation de suppression (SweetAlert)
     *   quand l'utilisateur clique « Oui, supprimer ».
     */
    protected $listeners = [
        'refreshList' => 'query',
        'onConfirmed' => 'performDelete',
    ];

    // Pas de sélection multiple : les actions sont ligne par ligne.
    public array $bulkActions = [];

    protected string $tableName = 'guide_questions';

    /** La question dont on attend la confirmation de suppression (sinon null). */
    public ?string $pendingDeleteId = null;

    public function columns(): array
    {
        $audiences = config('guide.audiences', []);

        return [
            Column::make('Question', 'question')
                ->sortable(),

            Column::make('Publics')
                ->format(function ($value, $column, $row) use ($audiences) {
                    return view('backend.guide.audiences-cell', [
                        'keys' => $row->audienceKeys(),
                        'audiences' => $audiences,
                    ]);
                }),

            Column::make('Ordre', 'position')
                ->sortable(),

            Column::make('État', 'is_active')
                ->sortable()
                ->format(function ($value, $column, $row) {
                    return view('backend.guide.status-cell', ['row' => $row]);
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.guide.actions', ['row' => $row]);
                }),
        ];
    }

    public function query(): Builder
    {
        $this->authorizeManager();

        return GuideQuestion::query()
            ->with('audiences')
            ->orderBy('position', 'asc')
            ->orderByDesc('created_at')
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where('question', 'like', '%' . $search . '%');
            });
    }

    // ------------------------------------------------------------------------
    // ACTIONS (ligne par ligne)
    // ------------------------------------------------------------------------

    /** Basculer publiée ↔ masquée. */
    public function toggleActive(string $id): void
    {
        $this->authorizeManager();

        $q = GuideQuestion::findOrFail($id);
        $q->update(['is_active' => ! $q->is_active]);

        // Le volet d'aperçu écoute « refreshList » : il reflète tout de suite
        // qu'une question vient d'être masquée ou re-publiée.
        $this->emit('refreshList');
    }

    /**
     * Premier temps : on retient la question visée et on ouvre la boîte de
     * confirmation. La vraie suppression n'a lieu qu'après le « Oui » (onConfirmed).
     */
    public function askDelete(string $id): void
    {
        $this->authorizeManager();

        $this->pendingDeleteId = $id;

        $this->alert('warning', 'Supprimer cette question ?', [
            'position' => 'center',
            'timer' => null,
            'toast' => false,
            'text' => 'Cette action est irréversible. La question et son ciblage seront supprimés.',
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

        // La suppression emporte le ciblage (clé étrangère en cascade).
        GuideQuestion::findOrFail($this->pendingDeleteId)->delete();
        $this->pendingDeleteId = null;

        // L'aperçu écoute « refreshList » : la question disparaît aussi du volet.
        $this->emit('refreshList');

        $this->alert('success', 'Question supprimée.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }
}
