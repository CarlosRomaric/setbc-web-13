<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Chargement;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class ChargementItemController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index(Request $request)
    {
        $this->authorize('CHARGEMENT DETAIL LISTE');
        session()->put('chargement_id',$request->id);
        $chargement = Chargement::with('year')->find($request->id);
        $data = [
            'chargement'=>$chargement
        ];
       
        
        return view('backend.chargement-item.index')->with($data);
    }
}
