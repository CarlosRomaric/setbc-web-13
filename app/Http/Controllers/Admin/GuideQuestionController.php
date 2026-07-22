<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;

/**
 * ============================================================================
 *  GESTION DU CONTENU DU GUIDE INTERACTIF
 * ============================================================================
 *
 * L'écran où un DEVELOPER saisit les questions/réponses du guide et choisit les
 * publics visés. Le contrôleur ne fait qu'ouvrir la page ; tout le travail vit
 * dans deux composants Livewire : la LISTE (Guide\GuideQuestionTable, un
 * DataTableComponent) et le FORMULAIRE en popup (Guide\CreateGuideQuestion, un
 * ModalComponent qui crée et édite).
 *
 * ⚠️ La porte est ici ET dans les composants : le contrôleur protège l'ACCÈS à
 * la page, mais un composant Livewire reçoit ensuite ses propres requêtes (clics
 * sur « Enregistrer », « Supprimer »…) sans repasser par cette route. Chacun doit
 * donc vérifier le rôle de son côté — voir GuideQuestionTable et CreateGuideQuestion.
 */
class GuideQuestionController extends Controller
{
    public function index()
    {
        // Réservé au rôle DEVELOPER (décision produit : c'est lui qui rédige le
        // contenu). abort_unless plutôt qu'une permission Gate, pour rester simple.
        abort_unless(optional(auth()->user())->isDeveloper(), 403);

        return view('backend.guide.index');
    }
}
