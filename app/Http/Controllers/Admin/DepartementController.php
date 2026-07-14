<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Departement;
use Illuminate\Http\Request;

/**
 * ============================================================================
 *  LISTE DES DÉPARTEMENTS D'UNE DÉLÉGATION
 * ============================================================================
 *
 * En Côte d'Ivoire, le territoire est découpé en délégations régionales, elles-
 * mêmes découpées en départements.
 *
 * Dans les formulaires, l'utilisateur choisit d'abord sa délégation, et la liste
 * des départements doit alors se mettre à jour toute seule — sans recharger la
 * page. C'est ce qu'on appelle deux listes déroulantes « liées ».
 *
 * Le JavaScript de la page appelle donc cette adresse en arrière-plan (« en
 * AJAX »), lui passe la délégation choisie, et remplit la seconde liste avec les
 * départements reçus en réponse.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN FICHIER ENTIER POUR CINQ LIGNES ?
 * ----------------------------------------------------------------------------
 *
 * Parce que cette méthode n'a STRICTEMENT RIEN à voir avec la connexion, et
 * qu'elle vivait pourtant dans LoginController. C'est typiquement le genre de
 * méthode qu'on ajoute « vite fait là où il y avait de la place », et qui, de
 * proche en proche, transforme un contrôleur en fourre-tout de 1000 lignes que
 * plus personne n'ose ouvrir.
 *
 * Un fichier de dix lignes au nom limpide vaut mieux qu'une méthode perdue dans
 * un fichier qui en fait mille.
 */
class DepartementController extends Controller
{
    /** Renvoie, au format JSON, les départements de la délégation demandée. */
    public function byDelegation(Request $request)
    {
        $delegation_id = $request->input('delegation_id');

        $departements = Departement::where('delegation_id', '=', $delegation_id)->get();

        // response()->json(...) convertit la liste en JSON, le format que le
        // JavaScript de la page sait lire.
        return response()->json($departements);
    }
}
