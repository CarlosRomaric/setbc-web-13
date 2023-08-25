<?php

namespace App\Http\Controllers\Admin;

use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;

class DepotventeController extends Controller
{
    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index(){
        $currentUser = Auth::user();
        session()->put('currentUser',$currentUser);
        return view('backend.depot-vente.index',compact('currentUser'));
    }
}
