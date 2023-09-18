<?php

namespace App\Http\Controllers\API;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Http\Requests\Auth\SignUpRequest;
use Log;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\Certification;
use App\Models\AgribusinessCSV;
use App\Models\AgribusinessSign;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

class RegisterController extends Controller
{
    public function register(SignUpRequest $request)
    {
        $request->phone = str_replace(' ','',$request->phone);
        $request->phone_pca = str_replace(' ','',$request->phone_pca);
        $request->deleguecontact = str_replace(' ','',$request->deleguecontact);

        Log::info("Gerant phone");
        Log::info($request->phone);
        Log::info("President Phone");
        Log::info($request->phone_pca);
        Log::info("Point Focale Phone");
        Log::info($request->deleguecontact);

        $delegation = Delegation::where('identifier','=',$request->delegation_id)->first();
    
    
        $agribusiness_sign = new AgribusinessSign;
        $agribusiness_sign->matricule = $request->matricule;
        $agribusiness_sign->name = $request->name;
        $agribusiness_sign->sigle = $request->sigle;
        $agribusiness_sign->delegation_id = $delegation->id;
        $agribusiness_sign->departement = $request->departement;
        $agribusiness_sign->managerfistname = $request->managerfistname;
        $agribusiness_sign->managerlastname = $request->managerlastname;

        $agribusiness_sign->name_pca = $request->name_pca;
        $agribusiness_sign->firstname_pca = $request->firstname_pca;
        $agribusiness_sign->phone_pca = str_replace(' ','',$request->phone_pca);
        $agribusiness_sign->email_pca = $request->email_pca;
        $agribusiness_sign->picture_front_identity_document_pca = $request->picture_front_identity_document_pca->store('piece-recto-identite-pca','public');
        $agribusiness_sign->picture_back_identity_document_pca = (!empty($request->picture_back_identity_document_pca))?$request->picture_back_identity_document_pca->store('piece-verso-identite-pca','public'):'';

        $agribusiness_sign->phone = $request->phone;
        $agribusiness_sign->address = $request->address;
        $agribusiness_sign->area = $request->area;
        $agribusiness_sign->city = $request->city;
        $agribusiness_sign->email = $request->email;

        $agribusiness_sign->choice_bank = ($request->choice_bank == 'null' || $request->choice_bank == null) ? '[""]':json_encode($request->choice_bank);
        $agribusiness_sign->certification_id = ($request->certification_id == 'null' || $request->certification_id == null) ? '[""]':json_encode($request->certification_id);

        $agribusiness_sign->photo_commercial_register = $request->photo_commercial_register->store('commercial-register','public');
        $agribusiness_sign->photo_dfe = $request->photo_dfe->store('dfe','public');
        $agribusiness_sign->portrait_photo_manager = $request->portrait_photo_manager->store('photo-portrait-manager','public');
        $agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
        $agribusiness_sign->picture_front_identity_document_manager = $request->picture_front_identity_document_manager->store('piece-recto-identite-manager','public');
        $agribusiness_sign->picture_back_identity_document_manager = (!empty($request->picture_back_identity_document_manager))?$request->picture_back_identity_document_manager->store('piece-verso-identite-manager','public'):'';
        

        $agribusiness_sign->deleguelastname = $request->deleguelastname;
        $agribusiness_sign->deleguefirstname = $request->deleguefirstname;
        $agribusiness_sign->deleguecontact = $request->deleguecontact;
        $agribusiness_sign->delegueemail = $request->delegueemail;
        $agribusiness_sign->deleguecity = $request->deleguecity;
        $agribusiness_sign->deleguebirthdate = $request->deleguebirthdate;
        $agribusiness_sign->deleguebirthplace = $request->deleguebirthplace;
        $agribusiness_sign->deleguebirthplace = $request->deleguebirthplace;
        $agribusiness_sign->deleguecontact = $request->deleguecontact;

        $agribusiness_sign->type_piece_delegue = $request->type_piece_delegue;
        $agribusiness_sign->sections_number = $request->sections_number;
        $agribusiness_sign->producers_number = $request->producers_number;
    	$agribusiness_sign->producers_file = $request->producers_file->store('fichier-producteurs','public');
   		$agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
   		$agribusiness_sign->type_piece_delegue = $request->type_piece_delegue;

        Log::info("before if statement");
        //dd($request->managerAndFocalPoint);
        Log::info($request->managerAndFocalPoint);
        if(!empty($request->managerAndFocalPoint)){

            $agribusiness_sign->picture_front_identity_document_focal_point = $agribusiness_sign->picture_front_identity_document_manager;
            $agribusiness_sign->picture_back_identity_document_focal_point = $agribusiness_sign->picture_back_identity_document_manager;

            $agribusiness_sign->deleguelastname = $agribusiness_sign->managerlastname;
            $agribusiness_sign->deleguefirstname = $agribusiness_sign->managerfistname;
            $agribusiness_sign->deleguecontact = $agribusiness_sign->phone;
            $agribusiness_sign->delegueemail = $agribusiness_sign->email;

        }else{
            Log::info("inside the else");
            $agribusiness_sign->deleguelastname = $request->deleguelastname;
            $agribusiness_sign->deleguefirstname = $request->deleguefirstname;
            $agribusiness_sign->deleguecontact = $request->deleguecontact;
            $agribusiness_sign->delegueemail = $request->delegueemail;

            $agribusiness_sign->picture_front_identity_document_focal_point = (!empty($request->picture_front_identity_document_focal_point)) ? $request->picture_front_identity_document_focal_point->store('piece-recto-identite-point-focal','public'):'';
    	    $agribusiness_sign->picture_back_identity_document_focal_point = (!empty($request->picture_back_identity_document_focal_point)) ? $request->picture_back_identity_document_focal_point->store('piece-verso-identite-point-focal','public'):'';

        }
        //dd($agribusiness_sign);
    	if($agribusiness_sign->save()){
            Log::info("inside save");
        	$user = new User;
        	AgribusinessSign::post($user->token(),$agribusiness_sign);

        	Mail::send('backend.user.createCooperative',[ 'data' => $agribusiness_sign->toArray()], function($message) {
    			$message->to(['e.botcheme@panelys.com','i.fleifel@panelys.com'])->subject('Demande Création de compte admin coopérative');
			});

            Log::info("after Agribusiness sign");

            return response()->json(['message' => 'votre demande d\'iniation de votre coopérative a bien été enregistré avec succès']);
        }else{
            Log::info("inside else save");
    		// return redirect('/sign-up')->with([
            // 	'message' => "Une erreur c'est produite veuillez réessayer",
            // 	'status' => 'error'
        	// ]);  
            return response()->json(['message' => 'oops ! une erreur s\'est produite']);
        }
    }
}
