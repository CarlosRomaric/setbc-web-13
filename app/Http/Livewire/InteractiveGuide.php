<?php

namespace App\Http\Livewire;

use App\Models\GuideQuestion;
use App\Support\GuideAudience;
use Illuminate\Support\Collection;
use Livewire\Component;

/**
 * ============================================================================
 *  LE VOLET DU GUIDE INTERACTIF
 * ============================================================================
 *
 * Ce composant ne fait qu'UNE chose : charger les questions visibles pour
 * l'utilisateur connecté, et les remettre à la vue. Tout le reste — ouvrir le
 * volet, passer d'une question à sa réponse, la lecture vocale — se passe côté
 * navigateur (Alpine.js), sans aller-retour au serveur : la liste est courte et
 * déjà chargée, autant la rendre instantanée pour des utilisateurs qui, par
 * définition, ne sont pas à l'aise avec l'outil.
 *
 * Le filtrage « qui voit quoi » n'est PAS refait ici : il vit dans les scopes du
 * modèle et dans GuideAudience, déjà testés (GuideQuestionVisibilityTest). Ce
 * composant ne fait que les appeler — une seule règle, un seul endroit.
 *
 * Le volet n'est même pas monté pour un utilisateur hors public : la mise en
 * page (backend/layouts/app.blade.php) l'entoure d'un test GuideAudience.
 */
class InteractiveGuide extends Component
{
    /**
     * Se re-rendre quand le contenu du guide change.
     *
     * Les composants de gestion (popup, table) émettent « refreshList » après un
     * ajout / une édition / une (dé)publication / une suppression. En écoutant le
     * même signal, l'APERÇU du rédacteur se met à jour tout seul, sans recharger
     * la page. $refresh = action magique de Livewire « recalcule et re-rends ».
     *
     * (Pour un utilisateur normal — coopérative, ADG — ce signal n'est jamais
     * émis dans sa session : il n'a pas les écrans de gestion. L'écoute est donc
     * sans effet pour lui, et sans coût.)
     */
    protected $listeners = ['refreshList' => '$refresh'];

    /**
     * Les questions à afficher pour l'utilisateur connecté.
     *
     * En APERÇU (DEVELOPER), on montre toutes les questions actives, tous publics
     * confondus, pour que le rédacteur voie l'ensemble de son contenu. Sinon, on
     * filtre sur les publics de l'utilisateur — la règle testée à part.
     */
    private function visibleQuestions(): Collection
    {
        $user = auth()->user();

        $query = GuideQuestion::query()->active()->ordered();

        if (! GuideAudience::canPreview($user)) {
            $query->forAudiences(GuideAudience::forUser($user));
        }

        return $query->get(['id', 'question', 'answer']);
    }

    public function render()
    {
        return view('livewire.interactive-guide', [
            'questions' => $this->visibleQuestions(),
            'isPreview' => GuideAudience::canPreview(auth()->user()),
        ]);
    }
}
