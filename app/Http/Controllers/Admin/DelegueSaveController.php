<?php

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Artisan;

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

    public function retry($phone)
    {

        $delegue = DelegueSave::where('phone',$phone)->get()->first();
        if(!is_null($delegue))
        {
            Artisan::call("delegue:save", [
                "--phone" => $phone
            ]);
    
            return response()->json([
                'status'=>true,
                'message'=>"Delegue Save Retry done!"
            ]);
        }else{
            return response()->json([
                'status'=>false,
                'message'=>"Delegue Save does exists!"
            ]);
        }


    }

    

    public function status(DelegueSave $delegue_save,Request $request)
    {
        if($request->state==1){
            $delegue_save->status = $request->state;
            $agribusiness = Agribusiness::find($delegue_save->agribusiness_id);
            DelegueSave::post(auth()->user()->token(),$delegue_save,$agribusiness->pos_id);

            Mail::send('backend.user.createDelegue', ['data' => $delegue_save->toArray()], function($message) {
    			$message->to(['e.botcheme@panelys.com','i.fleifel@panelys.com'])->subject('Demande Création de compte admin delegue');
			});

        }elseif($request->state==3){
            $delegue_save->status = $request->state;
            $agribusiness = Agribusiness::find($delegue_save->agribusiness_id);
            $user = User::where('agribusiness_id','=',$agribusiness->id)->where('type','=','COOPERATIVE')->first();
            $emailUser = $user->email;
            Mail::send('backend.user.accountDelegueRefuse', ['data' => $delegue_save->toArray()], function($message) use ($emailUser) {
    			$message->to(['e.botcheme@panelys.com','i.fleifel@panelys.com', $emailUser])->subject('Demande Création de compte admin delegue');
			});
            
        }else{
            $delegue_save->status = $request->state;
            
        }
    
        $delegue_save->update();
        return redirect()->back();
    }
}