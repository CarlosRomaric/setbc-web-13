<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Chargement;
use App\Support\ChargementDepuisAchatsAccess;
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

    /**
     * « Constituer depuis les achats » : un nouveau chargement, ou le
     * complément d'un chargement « En attente » encore vide.
     *
     * La permission est revérifiée par le composant à chaque action, et par
     * ConstitutionDepuisAchats à la validation : cette page n'est que la porte.
     *
     * @throws AuthorizationException
     */
    public function depuisAchats(?Chargement $chargement = null)
    {
        $this->authorize(ChargementDepuisAchatsAccess::PERMISSION);
        abort_unless(ChargementDepuisAchatsAccess::autorise(auth()->user()), 403, 'Le chargement depuis les achats n\'est pas ouvert à votre coopérative.');

        return view('backend.chargement.depuis-achats', [
            'chargementId' => optional($chargement)->id,
        ]);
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