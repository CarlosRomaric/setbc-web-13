<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Chargement;
use Illuminate\Http\Request;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;



class ChargementController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('CHARGEMENT LISTE');
        return view('backend.chargement.index');
    }
   
    public function destroy(Request $request, $id) {
        $chargement = Chargement::findOrFail($id);
        $chargement->delete();
        return response()->json(['message','le chargement a bien été supprimé avec succès']);
    }


    public function fix(Request $request)
    {
        if(isset($request['chargement_id']))
        {
            
            Artisan::call("chargement:doubleConfirm", [
                "--chargement" => $request['chargement_id']
            ]);
            
        }else{
            return response()->json([
                'code'=>400,
                'message'=>'chargement_id is missing'
            ]);
        }
    }





}