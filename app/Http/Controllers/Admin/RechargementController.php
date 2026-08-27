<?php

namespace App\Http\Controllers\Admin;

use App\Utilities\OSms;
use App\Models\Rechargement;
use App\Http\Clients\PushClient;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;


class RechargementController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('RECHARGEMENT AJOUT'); 
       
        return view('backend.rechargement.index');
    }

    public function rechargement_pos()
    {
        $this->authorize('RECHARGEMENT AJOUT');

        // Le numéro PUSH affiché en tête de page est celui du PCA de la coopérative
        // de l'utilisateur connecté — exactement la coopérative dont le tableau
        // liste les rechargements (voir RechargementPosTable::query()).
        //
        // Il reste null pour un compte sans coopérative rattachée, ou pour une
        // coopérative sans fiche d'inscription : la vue masque alors la ligne.
        $agribusiness = auth()->user()->agribusiness;

        return view('backend.rechargement.rechargement_pos', [
            'cooperativePushPhone' => $agribusiness ? $agribusiness->pcaPhone() : null,
        ]);
    }

    public function show()
    {
        $this->authorize('RECHARGEMENT LISTE');
       
        return view('backend.rechargement.show');
    }

}
