<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\GuideAudience;

/**
 * ============================================================================
 *  GESTION DU CONTENU DU GUIDE INTERACTIF
 * ============================================================================
 *
 * L'écran où un gestionnaire saisit les questions/réponses du guide et choisit
 * les publics visés. Le contrôleur ne fait qu'ouvrir la page ; tout le travail
 * vit dans deux composants Livewire : la LISTE (Guide\GuideQuestionTable, un
 * DataTableComponent) et le FORMULAIRE en popup (Guide\CreateGuideQuestion, un
 * ModalComponent qui crée et édite).
 *
 * ⚠️ La porte est ici ET dans les composants : le contrôleur protège l'ACCÈS à
 * la page, mais un composant Livewire reçoit ensuite ses propres requêtes (clics
 * sur « Enregistrer », « Supprimer »…) sans repasser par cette route. Chacun doit
 * donc revérifier la permission — voir GuideQuestionTable et CreateGuideQuestion.
 */
class GuideQuestionController extends Controller
{
    public function index()
    {
        // Réservé à la permission GUIDE GESTION (voir GuideAudience). Un admin
        // décide quels rôles la reçoivent ; par défaut le seeder la donne au
        // DEVELOPER, qui rédige le contenu.
        abort_unless(GuideAudience::canManage(auth()->user()), 403);

        return view('backend.guide.index');
    }
}
