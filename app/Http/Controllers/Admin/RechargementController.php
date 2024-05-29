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
        return view('backend.rechargement.rechargement_pos');
    }

    public function show()
    {
        $this->authorize('RECHARGEMENT LISTE');
       
        return view('backend.rechargement.show');
    }

}
