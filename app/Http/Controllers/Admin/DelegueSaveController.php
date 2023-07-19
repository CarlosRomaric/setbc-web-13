<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use Illuminate\Support\Facades\Mail;

class DelegueSaveController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */
    public function index()
    {
        $this->authorize('DELEGUE DEMANDE CREATION LISTE');

        return view('backend.delegue-save.index');
    }

    

    public function status(DelegueSave $delegue_save,Request $request)
    {
        if($request->state==1){
            $delegue_save->status = $request->state;
            $agribusiness = Agribusiness::find($delegue_save->agribusiness_id);
            DelegueSave::post(auth()->user()->token(),$delegue_save,$agribusiness->pos_id);

            Mail::send('backend.user.createCooperative', ['data' => $delegue_save->toArray()], function($message) {
    			$message->to(['e.botcheme@panelys.com','i.fleifel@panelys.com'])->subject('Demande Création de compte admin delegue');
			});

        }else{
            $delegue_save->status = $request->state;
        }
    
        $delegue_save->update();
        return redirect()->back();
    }
}