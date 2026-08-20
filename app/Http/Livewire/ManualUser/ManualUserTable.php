<?php

namespace App\Http\Livewire\ManualUser;

use App\Models\UserManual;
use App\Support\UserManualAccess;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;

/**
 * ============================================================================
 *  LA LISTE DES GUIDES UTILISATEUR (PDF)
 * ============================================================================
 *
 * Un tableau de données (recherche, tri, pagination) bâti sur le même socle que
 * les autres listes de l'application — AdgTable, FeeTable, GuideQuestionTable.
 * Il n'affiche QUE la liste : le dépôt d'un document se fait dans un popup
 * (CreateManualUser), ouvert par le bouton « Déposer un guide ».
 *
 * CHAQUE BOUTON A SA PERMISSION (voir UserManualAccess) :
 *   - MANUEL UTILISATEUR CONSULTATION -> voir la liste, télécharger
 *   - MANUEL UTILISATEUR EDITION      -> le bouton « Éditer »
 *   - MANUEL UTILISATEUR SUPPRESSION  -> le bouton « Supprimer »
 *
 * Un même utilisateur peut donc n'en voir qu'une partie. Les boutons absents ne
 * sont qu'un confort d'affichage : la vraie garde est plus bas, dans askDelete
 * et performDelete.
 *
 * ⚠️ PAS DE SUPPRESSION DE MASSE ICI, ET C'EST DÉLIBÉRÉ. Le socle
 * DataTableComponent fournit un « destroySelected » qui supprime les lignes
 * sélectionnées sans vérifier la moindre permission, et qui reste appelable
 * depuis le navigateur même sans bouton à l'écran. On laisse donc $bulkActions
 * vide ET on ne définit aucune méthode de suppression groupée : la seule
 * suppression possible est ligne par ligne, gardée et confirmée.
 */
class ManualUserTable extends DataTableComponent
{
    use LivewireAlert;
    use AuthorizesManualUser;

    /**
     * - refreshList : émis par le popup après un dépôt → on re-interroge la base
     *   pour que le nouveau document apparaisse.
     * - onConfirmed : émis par la boîte de confirmation de suppression.
     */
    protected $listeners = [
        'refreshList' => 'query',
        'onConfirmed' => 'performDelete',
    ];

    /** Aucune action groupée : voir l'avertissement de l'en-tête. */
    public array $bulkActions = [];

    protected string $tableName = 'user_manuals';

    /** Le document dont on attend la confirmation de suppression (sinon null). */
    public ?string $pendingDeleteId = null;

    public function columns(): array
    {
        $user = auth()->user();
        $canEdit = UserManualAccess::canEdit($user);
        $canDelete = UserManualAccess::canDelete($user);

        return [
            Column::make('Titre', 'title')
                ->sortable()
                ->searchable(),

            Column::make('Description', 'description')
                ->searchable()
                ->format(function ($value) {
                    // Une description longue casserait la mise en page de la
                    // ligne ; on la coupe ici, elle reste entière en base.
                    return $value ? \Illuminate\Support\Str::limit($value, 80) : '—';
                }),

            Column::make('Fichier', 'original_name')
                ->searchable()
                ->format(function ($value, $column, $row) {
                    return view('backend.user-manual.file-cell', ['row' => $row]);
                }),

            Column::make('Déposé le', 'created_at')
                ->sortable(),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) use ($canEdit, $canDelete) {
                    // On pose les deux questions UNE fois pour la colonne, pas
                    // une fois par ligne : la réponse est la même pour toutes.
                    return view('backend.user-manual.actions', [
                        'row' => $row,
                        'canEdit' => $canEdit,
                        'canDelete' => $canDelete,
                    ]);
                }),
        ];
    }

    public function query(): Builder
    {
        // Lire la liste demande déjà un droit : sans cette ligne, la requête
        // Livewire répondrait à n'importe quel utilisateur connecté.
        $this->authorizeViewer();

        return UserManual::query()
            ->with('uploader')
            // Le plus récent en tête : c'est presque toujours celui qu'on cherche
            // (dernière version d'un manuel, note de version du jour).
            ->orderByDesc('created_at');
    }

    // ------------------------------------------------------------------------
    // SUPPRESSION, EN DEUX TEMPS
    // ------------------------------------------------------------------------

    /**
     * Premier temps : on retient le document visé et on ouvre la confirmation.
     * La vraie suppression n'a lieu qu'après le « Oui » (onConfirmed).
     */
    public function askDelete(string $id): void
    {
        $this->authorizeDeleter();

        $this->pendingDeleteId = $id;

        $this->alert('warning', 'Supprimer ce guide ?', [
            'position' => 'center',
            'timer' => null,
            'toast' => false,
            'text' => "Le fichier PDF sera effacé du serveur. Cette action est irréversible : il faudra le redéposer.",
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
        // Reposée ici, et pas seulement dans askDelete : les deux méthodes sont
        // appelables séparément depuis le navigateur. Garder la première sans la
        // seconde laisserait la suppression réelle sans aucune vérification.
        $this->authorizeDeleter();

        if (! $this->pendingDeleteId) {
            return;
        }

        // deleteWithFile efface le PDF PUIS la ligne — voir le modèle pour
        // pourquoi cet ordre-là et pas l'inverse.
        UserManual::findOrFail($this->pendingDeleteId)->deleteWithFile();

        $this->pendingDeleteId = null;

        $this->emit('refreshList');

        $this->alert('success', 'Guide supprimé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }
}
