<?php

namespace App\Http\Livewire\ManualUser;

use App\Models\UserManual;
use App\Rules\RealPdfFile;
use App\Support\UploadLimit;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Livewire\WithFileUploads;
use LivewireUI\Modal\ModalComponent;

/**
 * ============================================================================
 *  LE FORMULAIRE DE DÉPÔT D'UN GUIDE — DANS UN POPUP
 * ============================================================================
 *
 * Ce composant est une FENÊTRE MODALE (il étend ModalComponent). Il s'ouvre
 * par-dessus la liste quand on clique sur « Déposer un guide », ou sur
 * « Éditer » d'une ligne. Le même popup sert donc à DÉPOSER et à MODIFIER :
 * c'est la présence d'un id au montage qui fait la différence.
 *
 * À l'édition, le PDF est FACULTATIF : corriger un titre mal orthographié ne
 * doit pas obliger à redéposer un fichier de 8 Mo. S'il est fourni, il remplace
 * l'ancien — et l'ancien est effacé du disque, sinon chaque correction laisserait
 * un PDF orphelin de plus.
 *
 * ⚠️ SÉCURITÉ : un composant Livewire reçoit ses propres requêtes réseau SANS
 * repasser par la route du contrôleur. On reprotège l'ouverture du popup ET
 * l'enregistrement (voir AuthorizesManualUser).
 *
 * Et comme le même popup sert aux deux gestes, la garde N'EST PAS LA MÊME selon
 * le cas : MANUEL UTILISATEUR AJOUT pour un dépôt, MANUEL UTILISATEUR EDITION
 * pour une correction. C'est la présence d'un id qui tranche — et il faut la
 * lire AVANT de choisir la garde, sans quoi quelqu'un n'ayant que le droit de
 * dépôt pourrait modifier une fiche existante en passant un id au montage.
 */
class CreateManualUser extends ModalComponent
{
    use LivewireAlert;
    use WithFileUploads;
    use AuthorizesManualUser;

    /** null = on dépose un nouveau guide ; sinon = l'UUID de celui qu'on modifie. */
    public ?string $editingId = null;

    // Champs du formulaire.
    public string $title = '';
    public ?string $description = null;

    /**
     * Le PDF choisi. Tant que le formulaire n'est pas enregistré, c'est un
     * fichier TEMPORAIRE géré par Livewire, pas encore le document final.
     */
    public $document;

    /** Le nom du fichier déjà en place, affiché à l'édition. */
    public ?string $currentFileName = null;

    /**
     * La taille maximale RÉELLEMENT acceptée, en kilo-octets.
     *
     * ⚠️ PAS config('setbc.user_manuals.max_size_kb') DIRECTEMENT. Ce réglage
     * dit ce qu'on VOUDRAIT accepter ; le php.ini du serveur, lui, dit ce qui
     * passe. Quand le second est plus bas, c'est lui qui gagne — et l'écran doit
     * annoncer sa valeur, pas la nôtre. Voir UploadLimit, écrit après avoir
     * rencontré exactement ce cas.
     */
    private function maxKilobytes(): int
    {
        return UploadLimit::maxKilobytes((int) config('setbc.user_manuals.max_size_kb'));
    }

    protected function rules(): array
    {
        return [
            'title' => 'required|string|max:190',
            'description' => 'nullable|string|max:1000',

            /**
             * Le PDF.
             *
             * - required / nullable -> obligatoire au dépôt, facultatif à
             *   l'édition (où l'on peut ne corriger que le titre).
             * - mimes:pdf -> écarte les extensions manifestement fausses et
             *   produit un message clair. ⚠️ Sous Livewire, cette règle ne
             *   regarde QUE l'extension : voir RealPdfFile, qui explique
             *   pourquoi et va lire le vrai contenu.
             * - RealPdfFile -> la vérification qui compte réellement.
             * - max -> en kilo-octets, réglable dans config/setbc.php. Voir ce
             *   fichier : Livewire a sa propre limite, plus haute, avec un message
             *   d'erreur bien moins clair.
             */
            'document' => array_filter([
                $this->editingId === null ? 'required' : 'nullable',
                'file',
                'mimes:pdf',
                'max:' . $this->maxKilobytes(),
                $this->document ? new RealPdfFile() : null,
            ]),
        ];
    }

    protected function messages(): array
    {
        $maxMo = round($this->maxKilobytes() / 1024, 1);

        return [
            'title.required' => 'Donnez un titre au guide.',
            'title.max' => 'Le titre est trop long (190 caractères au maximum).',
            'description.max' => 'La description est trop longue (1 000 caractères au maximum).',

            /**
             * ⚠️ CE MESSAGE PARLE DE DEUX SITUATIONS, ET C'EST VOULU.
             *
             * « required » se déclenche aussi quand l'utilisateur A choisi un
             * fichier, mais que celui-ci n'est jamais arrivé jusqu'ici : PHP le
             * rejette AVANT le formulaire quand il dépasse upload_max_filesize.
             * Le serveur ne peut pas distinguer les deux cas — il voit un champ
             * vide, un point c'est tout.
             *
             * Dire seulement « Choisissez le fichier PDF à déposer » accuse alors
             * l'utilisateur de ne pas avoir fait ce qu'il vient de faire, et le
             * laisse recommencer indéfiniment. C'est exactement ce qui s'est
             * produit, avec un PDF de plus de 2 Mo.
             */
            'document.required' => "Aucun fichier n'est arrivé. Choisissez un PDF — et s'il en dépasse "
                . "{$maxMo} Mo, il a été refusé par le serveur avant d'arriver ici.",

            'document.mimes' => 'Le document doit être un fichier PDF.',
            'document.max' => "Le fichier est trop volumineux ({$maxMo} Mo au maximum).",
        ];
    }

    public function mount(?string $manualId = null): void
    {
        // La garde dépend du geste : un id au montage = une édition.
        $manualId === null ? $this->authorizeCreator() : $this->authorizeEditor();

        if ($manualId !== null) {
            $manual = UserManual::findOrFail($manualId);

            $this->editingId = $manual->id;
            $this->title = $manual->title;
            $this->description = $manual->description;
            $this->currentFileName = $manual->original_name;
        }
    }

    public function save(): void
    {
        // On repose la question ici, sur l'état RÉEL du composant : entre le
        // montage et l'enregistrement, editingId a pu être posé par une requête
        // fabriquée. Le vérifier une seule fois au montage ne suffirait pas.
        $this->editingId === null ? $this->authorizeCreator() : $this->authorizeEditor();

        $this->validate();

        $payload = [
            'title' => trim($this->title),
            'description' => $this->description !== null ? trim($this->description) : null,
        ];

        $manual = $this->editingId !== null
            ? UserManual::findOrFail($this->editingId)
            : new UserManual();

        // ⚠️ On garde de quoi effacer l'ANCIEN fichier, mais seulement APRÈS que
        // le nouveau soit écrit et la ligne enregistrée. Effacer d'abord, c'est
        // risquer de se retrouver sans aucun des deux si l'écriture échoue.
        $previousDisk = $manual->exists ? $manual->disk : null;
        $previousPath = $manual->exists ? $manual->file_path : null;

        if ($this->document) {
            $disk = config('setbc.user_manuals.disk');

            /**
             * store() range le fichier sous un nom TIRÉ AU HASARD. On ne réutilise
             * jamais le nom d'origine : deux dépôts homonymes s'écraseraient, et un
             * nom fabriqué (« ../../.env ») pourrait faire écrire ailleurs que prévu.
             * Le nom d'origine est conservé à côté, pour le rendre au téléchargement.
             */
            $payload['disk'] = $disk;
            $payload['file_path'] = $this->document->store('user-manuals', $disk);
            $payload['original_name'] = $this->document->getClientOriginalName();
            $payload['file_size'] = $this->document->getSize();
        }

        if (! $manual->exists) {
            $payload['uploaded_by'] = auth()->id();
        }

        $manual->fill($payload)->save();

        // Le remplacement a réussi : l'ancien PDF n'est plus référencé par rien,
        // on l'efface pour ne pas laisser le disque se remplir d'orphelins.
        if ($this->document && $previousPath !== null && $previousPath !== $manual->file_path) {
            \Illuminate\Support\Facades\Storage::disk($previousDisk)->delete($previousPath);
        }

        $wasEditing = $this->editingId !== null;

        $this->closeModal();
        $this->emit('refreshList');

        $this->alert('success', $wasEditing ? 'Guide mis à jour.' : 'Guide déposé.', [
            'position' => 'top-end',
            'timer' => 3000,
            'toast' => true,
        ]);
    }

    public function render()
    {
        return view('livewire.manual-user.create-manual-user', [
            // La vue affiche la limite RÉELLE, et signale à un administrateur
            // que c'est le serveur qui bride — sinon il chercherait longtemps
            // dans le .env une valeur qui n'y changera rien.
            'maxMegabytes' => UploadLimit::maxMegabytes((int) config('setbc.user_manuals.max_size_kb')),
            'cappedByServer' => UploadLimit::isCappedByServer((int) config('setbc.user_manuals.max_size_kb')),
        ]);
    }
}
