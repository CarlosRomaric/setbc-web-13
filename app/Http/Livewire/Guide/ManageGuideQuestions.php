<?php

namespace App\Http\Livewire\Guide;

use App\Models\GuideQuestion;
use App\Support\GuideAudience;
use Illuminate\Validation\Rule;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\Component;

/**
 * ============================================================================
 *  L'ÉCRAN DE GESTION DU GUIDE (rôle DEVELOPER)
 * ============================================================================
 *
 * Un formulaire pour ajouter/modifier une question, et la liste de toutes les
 * questions existantes. Le même composant fait les deux — comme l'écran de
 * rechargement (créer + historique sur une page).
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes (chaque clic
 * sur « Enregistrer », « Supprimer »… est un appel réseau séparé) SANS repasser
 * par la route du contrôleur. Le contrôleur protège l'ouverture de la page ; ici
 * on reprotège CHAQUE action qui écrit, avec le même contrôle de rôle. Sans ça,
 * un utilisateur authentifié non-DEVELOPER pourrait appeler « delete » à la main.
 */
class ManageGuideQuestions extends Component
{
    use LivewireAlert;

    /** null = on crée ; sinon = l'UUID de la question en cours d'édition. */
    public ?string $editingId = null;

    // Champs du formulaire.
    public string $question = '';
    public string $answer = '';
    public array $selectedAudiences = [];
    public int $position = 0;
    public bool $isActive = true;

    /** La question dont on demande confirmation de suppression (sinon null). */
    public ?string $confirmingDeleteId = null;

    protected function rules(): array
    {
        return [
            'question' => 'required|string|max:500',
            'answer' => 'required|string',
            // Au moins un public : une question qui ne vise personne ne s'affiche
            // nulle part — autant l'interdire à la saisie.
            'selectedAudiences' => 'required|array|min:1',
            // Chaque public coché doit exister dans config/guide.php : on ne laisse
            // pas écrire une valeur libre en base.
            'selectedAudiences.*' => ['string', Rule::in(GuideAudience::keys())],
            'position' => 'integer|min:0',
        ];
    }

    protected function messages(): array
    {
        return [
            'question.required' => 'La question est obligatoire.',
            'question.max' => 'La question ne peut pas dépasser 500 caractères.',
            'answer.required' => 'La réponse est obligatoire.',
            'selectedAudiences.required' => 'Choisissez au moins un public.',
            'selectedAudiences.min' => 'Choisissez au moins un public.',
        ];
    }

    public function mount(): void
    {
        $this->authorizeDeveloper();
    }

    /** Le garde de rôle, appelé au montage ET avant chaque écriture. */
    private function authorizeDeveloper(): void
    {
        abort_unless(optional(auth()->user())->isDeveloper(), 403);
    }

    // ------------------------------------------------------------------------
    // ENREGISTRER (création ou mise à jour)
    // ------------------------------------------------------------------------

    public function save(): void
    {
        $this->authorizeDeveloper();

        $data = $this->validate();

        $wasEditing = $this->editingId !== null;

        if ($wasEditing) {
            $q = GuideQuestion::findOrFail($this->editingId);
            $q->update([
                'question' => $data['question'],
                'answer' => $data['answer'],
                'position' => $data['position'],
                'is_active' => $this->isActive,
            ]);
            // On repart des publics cochés : on efface les anciens, on réécrit.
            $q->audiences()->delete();
        } else {
            $q = GuideQuestion::create([
                'question' => $data['question'],
                'answer' => $data['answer'],
                'position' => $data['position'],
                'is_active' => $this->isActive,
                'created_by' => auth()->id(),
            ]);
        }

        foreach ($this->selectedAudiences as $audience) {
            $q->audiences()->create(['audience' => $audience]);
        }

        $this->resetForm();

        $this->alert('success', $wasEditing ? 'Question mise à jour.' : 'Question ajoutée.');
    }

    // ------------------------------------------------------------------------
    // ÉDITER / ANNULER
    // ------------------------------------------------------------------------

    public function edit(string $id): void
    {
        $this->authorizeDeveloper();

        $q = GuideQuestion::with('audiences')->findOrFail($id);

        $this->editingId = $q->id;
        $this->question = $q->question;
        $this->answer = $q->answer;
        $this->selectedAudiences = $q->audienceKeys();
        $this->position = (int) $q->position;
        $this->isActive = (bool) $q->is_active;
    }

    public function cancelEdit(): void
    {
        $this->resetForm();
    }

    // ------------------------------------------------------------------------
    // ACTIVER/DÉSACTIVER, SUPPRIMER
    // ------------------------------------------------------------------------

    public function toggleActive(string $id): void
    {
        $this->authorizeDeveloper();

        $q = GuideQuestion::findOrFail($id);
        $q->update(['is_active' => ! $q->is_active]);
    }

    /** Premier temps : demander confirmation (affiche « Confirmer / Annuler »). */
    public function confirmDelete(string $id): void
    {
        $this->authorizeDeveloper();
        $this->confirmingDeleteId = $id;
    }

    public function cancelDelete(): void
    {
        $this->confirmingDeleteId = null;
    }

    /** Second temps : la suppression réelle. */
    public function delete(string $id): void
    {
        $this->authorizeDeveloper();

        GuideQuestion::findOrFail($id)->delete();

        $this->confirmingDeleteId = null;

        // Si on supprimait la question qu'on était en train d'éditer, on remet le
        // formulaire à zéro pour ne pas rester sur un fantôme.
        if ($this->editingId === $id) {
            $this->resetForm();
        }

        $this->alert('success', 'Question supprimée.');
    }

    // ------------------------------------------------------------------------

    private function resetForm(): void
    {
        $this->reset(['editingId', 'question', 'answer', 'selectedAudiences', 'position']);
        // reset() remet les booléens à false ; on veut « actif » par défaut.
        $this->isActive = true;
        $this->resetValidation();
    }

    public function render()
    {
        return view('livewire.guide.manage-guide-questions', [
            'questions' => GuideQuestion::with('audiences')->ordered()->get(),
            'audiences' => config('guide.audiences', []),
        ]);
    }
}
