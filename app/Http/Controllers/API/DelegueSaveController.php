<?php

namespace App\Http\Controllers\API;

use App\Models\User;
use App\Models\DelegueSave;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;

class DelegueSaveController extends Controller
{
    public function reject(Request $request){
        $rules = [
            'phone' => 'required|numeric', // Example rule for phone number
            'raison' => 'required|string', // Example rule for reason
        ];

        // Create an instance of validator to validate input
        $validator = Validator::make($request->all(), $rules);
        if ($validator->fails()) {
            // Return validation errors
            return response()->json(['errors' => $validator->errors()], 400);
        }
        $phone = $request->get('phone');
        $raison = $request->get('raison');

        $delegue_save = DelegueSave::where('phone',$phone)->first();
        $delegue_save->status = 3;
        $delegue_save->save();
        $agribusiness = Agribusiness::find($delegue_save->agribusiness_id);
        $user = User::where('agribusiness_id','=',$agribusiness->id)->where('type','=','COOPERATIVE')->first();
        $emailUser = $user->email;
        $data = $delegue_save->toArray();
        $data['raison']=$raison;
        Mail::send('backend.user.accountDelegueRefuse', ['data' => $delegue_save->toArray()], function($message) use ($emailUser) {
            $message->to(['e.botcheme@panelys.com','i.fleifel@panelys.com', $emailUser])->subject('Demande Création de compte admin delegue');
        });


    }
}
