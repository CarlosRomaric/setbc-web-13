<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Rechargement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use App\Utilities\OSms;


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
        return view('backend.rechargement.rechargement_pos');
    }

    public function show()
    {
        $this->authorize('RECHARGEMENT LISTE');
        return view('backend.rechargement.show');
    }

}
