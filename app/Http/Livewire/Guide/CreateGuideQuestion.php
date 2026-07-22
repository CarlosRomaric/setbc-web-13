<?php

namespace App\Http\Livewire\Guide;

use App\Models\GuideQuestion;
use App\Support\GuideAudience;
use Illuminate\Validation\Rule;
use LivewireUI\Modal\ModalComponent;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * ============================================================================
 *  LE FORMULAIRE D'UNE QUESTION DU GUIDE — DANS UN POPUP (rôle DEVELOPER)
 * ============================================================================
 *
 * Ce composant est une FENÊTRE MODALE (il étend ModalComponent, comme l'écran
 * de création d'un délégué). Il s'ouvre par-dessus la liste quand on clique sur
 * « Ajouter une question », ou sur « Éditer » d'une ligne. Le même popup sert
 * donc à CRÉER et à MODIFIER : c'est la présence d'un id au montage qui fait la
 * différence.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. Le contrôleur protège l'ouverture de la
 * page ; ici on reprotège l'ouverture du popup ET l'enregistrement avec le même
 * contrôle de rôle. Sans ça, un utilisateur authentifié non-DEVELOPER pourrait
 * appeler « save » à la main.
 */
class CreateGuideQuestion extends ModalComponent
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

    /**
     * Le popup peut être ouvert avec l'id d'une question à éditer (émis par le
     * bouton « Éditer » de la liste) ou sans rien (ajout). LivewireUI passe les
     * attributs d'ouverture ici en argument de mount.
     */
    public function mount(?string $questionId = null): void
    {
        $this->authorizeDeveloper();

        if ($questionId !== null) {
            $q = GuideQuestion::with('audiences')->findOrFail($questionId);

            $this->editingId = $q->id;
            $this->question = $q->question;
            $this->answer = $q->answer;
            $this->selectedAudiences = $q->audienceKeys();
            $this->position = (int) $q->position;
            $this->isActive = (bool) $q->is_active;
        }
    }

    /** Le garde de rôle, appelé au montage ET avant l'écriture. */
    private function authorizeDeveloper(): void
    {
        abort_unless(optional(auth()->user())->isDeveloper(), 403);
    }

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

        // On ferme le popup et on demande à la liste de se rafraîchir : la
        // nouvelle question (ou la modification) apparaît sans recharger la page.
        $this->closeModal();
        $this->emit('refreshList');

        $this->alert('success', $wasEditing ? 'Question mise à jour.' : 'Question ajoutée.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }

    public function render()
    {
        return view('livewire.guide.create-guide-question', [
            'audiences' => config('guide.audiences', []),
        ]);
    }
}
