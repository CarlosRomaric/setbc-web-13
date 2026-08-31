<?php

namespace App\Http\Controllers\Admin;

use Log;
use Carbon\Carbon;
use App\Models\User;
use App\Models\Delegation;
use App\Traits\RedisTrait;
use App\Models\Departement;
use Illuminate\Support\Str;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Models\Certification;
use App\Models\PasswordReset;
use App\Models\AgribusinessCSV;
use App\Models\AgribusinessSign;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Storage;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Support\Facades\Password;
use App\Http\Requests\Auth\SignUpRequest;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Tools\ThrottlesLogins;
use App\Http\Controllers\Tools\CredentialsTrait;
use App\Http\Requests\Auth\SignupStepOneRequest;
use App\Http\Requests\Auth\SignupStepTwoRequest;
use App\Http\Requests\Password\ResetPasswordRequest;
use App\Http\Requests\Password\ForgotPasswordRequest;
use App\Notifications\Password\PasswordResetNotification;
use App\Notifications\Password\PasswordForgotNotification;

class LoginController extends Controller
{
    use CredentialsTrait, ThrottlesLogins, RedisTrait;

    public $maxAttempts = 5;

    public $decayMinutes = 1;

    public function showLoginForm()
    {
        return view('backend.auth.login');
    }

    public function area()
    {
        return ['NORD', 'SUD', 'EST', 'OUEST', 'NORD_EST', 'NORD_OUEST', 'SUD_EST', 'SUD_OUEST'];
    }

    public function showForgetForm()
    {
        return view('backend.auth.forget');
    }

    public function showSignUpForm()
    {

        $test = false;
        if (env('env') == 'qa' && isset(request()->test)) {
            $test = true;
        }

        $csvFile = 'public/cooperatives.csv';
        $csvFilePath = storage_path('app/' . $csvFile);

        //$csvData = array_map('str_getcsv', file($csvFilePath));
        $csvDataAll = file($csvFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $csvData = array_slice($csvDataAll, 1);

        $objetsDonnees = [];


        foreach ($csvData as $key => $ligne) {

            $cellules = explode(';', $ligne);

            $objetDonnee[] = new AgribusinessCSV([
                'matricule' => $cellules[0], // Assurez-vous que les indices correspondent aux colonnes
                'sigle' => $cellules[1],
                'denomination' => $cellules[2],
                'contact' => $cellules[3],
                'typefournisseur' =>  $cellules[4],
            ]);
            $objetsDonnees[$key] = $objetDonnee[$key]->toArray();
        }

        //$objetsDonnees=$objetDonnee[0]->toArray();
        //dump($objetsDonnees);
        //dump(json_encode($objetsDonnees));
        session()->put('csvData', $objetsDonnees);

        //dump(session()->get('csvData'));

        // return view('backend.auth.sign-up',['area'=>$this->area(),'cities'=>$this->cities(),'delegations'=>Delegation::all(),'departements'=>Departement::all()]);
        return view('backend.auth.sign-up', ['delegations' => Delegation::all(), 'certifications' => Certification::orderBy('created_at', 'DESC')->get()]);
    }

    /**
     * Page d'indisponibilité de l'inscription.
     *
     * Les nouvelles coopératives ne s'enregistrent plus elles-mêmes : elles sont
     * intégrées au Système National de Traçabilité depuis le SIDORE. Les quatre
     * points d'entrée du formulaire (les deux GET et les deux POST) aboutissent
     * tous ici, pour qu'aucun ne reste ouvert.
     */
    public function inscriptionIndisponible()
    {
        return view('backend.auth.signup-unavailable');
    }

    /**
     * Réponse opposée aux POST du formulaire, qui sont appelés en AJAX : le
     * même message, dans la forme JSON que les vues signup-step-* savent lire.
     *
     * Branchée directement sur les routes signup-step-1 et signup-step-2, donc
     * sans le FormRequest d'origine : une soumission mal formée doit recevoir
     * ce refus, et non la redirection de validation vers le formulaire.
     */
    public function inscriptionIndisponiblePost()
    {
        return response()->json([
            'status' => 'unavailable',
            'message' => "Le formulaire d'inscription n'est plus disponible. Les nouvelles coopératives sont intégrées au Système National de Traçabilité directement depuis le SIDORE. Veuillez contacter la Délégation Régionale du Conseil du Café-Cacao dont vous dépendez.",
            'redirect_url' => route('backend.auth.signup-unavailable'),
        ], 403);
    }

    public function showSignUpFormCoopStepOne(Request $request)
    {
        if ((session()->get('keyMatricule') !== null)) {
            $redisKey = 'formCoop:' . session()->get('keyMatricule')[0];
            return redirect("/inscription_");
        }


        $test = false;
        if (env('env') == 'qa' && isset(request()->test)) {
            $test = true;
        }


        /*
        $csvFile = 'public/cooperatives.csv';
        $csvFilePath = storage_path('app/' . $csvFile);

        //$csvData = array_map('str_getcsv', file($csvFilePath));
        $csvDataAll = file($csvFilePath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $csvData = array_slice($csvDataAll, 1);

        $objetsDonnees = [];


        foreach ($csvData as $key => $ligne) {

            $cellules = explode(';', $ligne);

            $objetDonnee[] = new AgribusinessCSV([
                'matricule' => $cellules[0], // Assurez-vous que les indices correspondent aux colonnes
                'sigle' => $cellules[1],
                'denomination' => $cellules[2],
                'contact' => $cellules[3],
                'typefournisseur' =>  $cellules[4],
            ]);
            $objetsDonnees[$key] = $objetDonnee[$key]->toArray();
        }

        session()->put('csvData', $objetsDonnees);
        //session()->forget('infoCoop');
        */
        return view('backend.auth.signup-step-1', ['delegations' => Delegation::all(), 'certifications' => Certification::orderBy('created_at', 'DESC')->get()]);
    }

    // public function showSignUpFormCoopStepTwo(Request $request)
    // {
    //     $matricule = $request->get('matricule');

    //     if(session()->get('keyMatricule')==null){
    //             if(is_null($matricule))
    //             {
    //                 return redirect()->to('/inscription');
    //             }else{
    //                 if(Redis::exists("formCoop:".$matricule))
    //                 {
    //                     $myRequest = json_decode(Redis::get($redisKey), true);
    //                     return view('backend.auth.signup-step-2', ['delegations'=>Delegation::all(), 'certifications'=>Certification::all(),'myRequest'=>$myRequest]);

    //                 }
    //             }
    //     }else{

    //         $redisKey = session()->get('keyMatricule')[0];
    //         $myRequest = json_decode(Redis::get($redisKey), true);
    //         return view('backend.auth.signup-step-2', ['delegations'=>Delegation::all(), 'certifications'=>Certification::all(),'myRequest'=>$myRequest]);
    //         if(empty($myRequest)){
    //             return redirect()->to('/inscription');
    //         }
    //     }
    // }



    public function showSignUpFormCoopStepTwo(Request $request)
    {


        // Define a variable for the redirect URL
        $redirectUrl = '/inscription';
        // Try to get the matricule from the request or the session
        $matricule = $request->get('matricule') ?? session()->get('keyMatricule')[0] ?? null;

        // Redirect if no matricule is found
        if (is_null($matricule)) {
            return redirect()->to($redirectUrl);
        }

        // Vérification si le matricule existe déjà dans AgribusinessSign
        if (AgribusinessSign::where('matricule', $matricule)->exists()) {
            return redirect()->to($redirectUrl);
        }

        // Vérification si le matricule existe déjà dans AgribusinessSign
        if (Agribusiness::where('reference', $matricule)->exists()) {
            return redirect()->to($redirectUrl);
        }

        // Define the Redis key
        $redisKey = $matricule;

        // Check if the Redis key exists and get the request data
        if (Redis::exists($redisKey)) {

            session()->push('keyMatricule', $redisKey, 86400);

            $myRequest = json_decode(Redis::get($redisKey), true);

            // Redirect if the request data is empty
            if (empty($myRequest)) {
                return redirect()->to($redirectUrl);
            }

            // Fetch delegations and certifications only once
            $delegations = Delegation::all();
            $certifications = Certification::all();

            return view('backend.auth.signup-step-2', [
                'delegations' => $delegations,
                'certifications' => $certifications,
                'myRequest' => $myRequest
            ]);
        }

        // Redirect if the Redis key does not exist
        return redirect()->to($redirectUrl);
    }

    public function reject(Request $request)
    {
        $rules = [
            'phone' => 'required|numeric', // Example rule for phone number
            'raison' => 'required|string', // Example rule for reason
        ];

        // Create an instance of validator to validate input
        $validator = Validator::make($request->all(), $rules);

        // Check if the validation fails
        if ($validator->fails()) {
            // Return validation errors
            return response()->json(['errors' => $validator->errors()], 400);
        }

        // Validation passed, continue with your logic here
        $phone = $request->get('phone');
        $raison = $request->get('raison');

        $agribusiness_sign = AgribusinessSign::where('phone_pca', $phone)->get()->first();

        if (is_null($agribusiness_sign)) {
            $agribusiness_sign = AgribusinessSign::where('phone', $phone)->get()->first();
        }

        if (!is_null($agribusiness_sign)) {
            $data = $agribusiness_sign->toArray();
            $data['raison'] = $raison;

            Mail::send('emails.others.rejetCooperative', ['data' => $data], function ($message) use ($agribusiness_sign) {
                $message->to(['e.botcheme@panelys.com', 'i.fleifel@panelys.com', $agribusiness_sign->email])->subject('SETBC - NON CONFORMITE DES COOPERATIVES :   ' . $agribusiness_sign->sigle);
            });

            $agribusiness_sign->delete();


            // Return success response
            return response()->json(['message' => "Cooperative: $agribusiness_sign->sigle is deleted!"], 200);
        } else {
            return response()->json(['errors' => "Cooperative not found with phone: $phone"], 400);
        }
    }




    public function cities()
    {

        $url = url('/js/ci.json');

        //dd($url);

        $curl = curl_init($url);
        //curl_setopt($curl, CURLOPT_TIMEOUT, 2);
        //dd($curl);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        //for debug only!
        // curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        // curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp);
    }

    public function login(LoginRequest $request)
    {
        //dd($request->login);
        // If the class is using the ThrottlesLogins trait, we can automatically throttle
        // the login attempts for this application. We'll key this by the username and
        // the IP address of the client making these requests into this application.
        if (
            method_exists($this, 'hasTooManyLoginAttempts') &&
            $this->hasTooManyLoginAttempts($request)
        ) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }


        if (auth()->attempt($this->credentials($request), $request->has('remember_me'))) {

            $password = auth()->user()->password;

            //dd($hashedPassword, auth()->user()->password);
            if (auth()->user()->first_activation) {

                return redirect()->route('backend.auth.changePassword');
            } else {



                if (isset(auth()->user()->agribusiness) && auth()->user()->agribusiness->status == 0) {

                    $this->accessDenied($request);
                    return back()->withInput($request->input())->with([
                        'status' => 'error',
                        //'message' => 'Votre compte a été désactivé, merci de vous renseigner auprès de votre délégation régionale.'
                        'message' => 'Votre compte a été désactivé, merci de vous renseigner auprès de votre coopérative.'
                    ]);
                }

                if (auth()->user()->is_active == 0) {

                    $this->accessDenied($request);



                    return back()->withInput($request->input())->with([
                        'status' => 'error',
                        //'message' => 'Votre compte a été désactivé,  merci de vous renseigner auprès de votre délégation régionale.'
                        'message' => 'Votre compte a été désactivé,  merci de vous renseigner auprès de votre coopérative'
                    ]);
                }



                if (auth()->user()->isDelegue() || auth()->user()->isPisteur() || auth()->user()->isPartner()) {
                    $this->accessDenied($request);
                }

                $this->clearLoginAttempts($request);



                return redirect()->route('backend.dashboard');
            }
        }

        // If the login attempt was unsuccessful we will increment the number of attempts
        // to login and redirect the user back to the login form. Of course, when this
        // user surpasses their maximum number of attempts they will get locked out.
        $this->incrementLoginAttempts($request);

        $countLoginAttempts = $this->maxAttempts - $this->countLoginAttempts($request);

        return back()->withInput($request->input())->with([
            'status' => 'error',
            'message' => "Echec de connexion. \n" .
                "Veuillez vérifier vos informations et réessayez. \n" .
                ($countLoginAttempts > 0
                    ? "Il vous reste " . ($countLoginAttempts === 1
                        ? "une tentative"
                        : "$countLoginAttempts tentatives") . " avant le blocage de votre compte."
                    : "Ceci est votre dernière tentative avant le blocage de votre compte.")
        ]);
    }

    public function showChangePassword()
    {
        return view('backend.auth.changePassword');
    }

    public function changePassword(Request $request)
    {

        $rules = [
            'oldPassword' => 'required',
            'password' => 'required|min:8|confirmed',

        ];

        $messages = [
            'oldPassword.required' => 'Le mot de passe actuel est obligatoire',
            'password.min' => "Votre mot de passe doit contenir au moins 8 caractères. Veuillez réessayer",
            "password.confirmed" => "Les nouveaux mots de passe saisis ne correspondent pas. Veuillez réessayer."
        ];

        // Valider les entrées
        $request->validate($rules, $messages);


        $user = User::find(auth()->user()->id);


        // Vérifier si l'ancien mot de passe est correct
        if (Hash::check($request->oldPassword, $user->password)) {
            // Hacher le nouveau mot de passe et le mettre à jour
            $user->password = Hash::make($request->password);
            $user->first_activation = false;
            $user->save();

            // Rediriger avec un message de succès
            return redirect()->route('backend.dashboard')->with('success', 'Le mot de passe a été changé avec succès.');
        } else {
            // Si l'ancien mot de passe est incorrect, rediriger avec une erreur
            return redirect()->back()->withErrors(['oldPassword' => 'L\'ancien mot de passe est incorrect.']);
        }
    }

    public function checkMatricule(Request $request)
    {
        $redisKey = 'formCoop:' . $request->matricule;
        session()->push('keyMatricule', $redisKey, 86400);
        return response()->json(['message' => 'renseigner a nouveau le formulaire.']);
    }

    public function sign_up(SignUpRequest $request)
    {


        //dd($request->all());
        $request->phone = str_replace(' ', '', $request->phone);
        $request->phone_pca = str_replace(' ', '', $request->phone_pca);
        $request->deleguecontact = str_replace(' ', '', $request->deleguecontact);

        Log::info("Gerant phone");
        Log::info($request->phone);
        Log::info("President Phone");
        Log::info($request->phone_pca);
        Log::info("Point Focale Phone");
        Log::info($request->deleguecontact);

        $delegation = Delegation::where('identifier', '=', $request->delegation_id)->first();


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
        $agribusiness_sign->phone_pca = str_replace(' ', '', $request->phone_pca);
        $agribusiness_sign->email_pca = $request->email_pca;
        $agribusiness_sign->picture_front_identity_document_pca = $request->picture_front_identity_document_pca->store('piece-recto-identite-pca', 'public');
        $agribusiness_sign->picture_back_identity_document_pca = (!empty($request->picture_back_identity_document_pca)) ? $request->picture_back_identity_document_pca->store('piece-verso-identite-pca', 'public') : '';

        $agribusiness_sign->phone = $request->phone;
        $agribusiness_sign->address = $request->address;
        $agribusiness_sign->area = $request->area;
        $agribusiness_sign->city = $request->city;
        $agribusiness_sign->email = $request->email;

        $agribusiness_sign->choice_bank = ($request->choice_bank == 'null' || $request->choice_bank == null) ? '[""]' : json_encode($request->choice_bank);
        $agribusiness_sign->certification_id = ($request->certification_id == 'null' || $request->certification_id == null) ? '[""]' : json_encode($request->certification_id);

        $agribusiness_sign->photo_commercial_register = $request->photo_commercial_register->store('commercial-register', 'public');
        $agribusiness_sign->photo_dfe = $request->photo_dfe->store('dfe', 'public');
        $agribusiness_sign->portrait_photo_manager = $request->portrait_photo_manager->store('photo-portrait-manager', 'public');
        $agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
        $agribusiness_sign->picture_front_identity_document_manager = $request->picture_front_identity_document_manager->store('piece-recto-identite-manager', 'public');
        $agribusiness_sign->picture_back_identity_document_manager = (!empty($request->picture_back_identity_document_manager)) ? $request->picture_back_identity_document_manager->store('piece-verso-identite-manager', 'public') : '';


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
        $agribusiness_sign->producers_file = $request->producers_file->store('fichier-producteurs', 'public');
        $agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
        $agribusiness_sign->type_piece_delegue = $request->type_piece_delegue;

        Log::info("before if statement");
        //dd($request->managerAndFocalPoint);
        Log::info($request->managerAndFocalPoint);
        if (!empty($request->managerAndFocalPoint)) {

            $agribusiness_sign->picture_front_identity_document_focal_point = $agribusiness_sign->picture_front_identity_document_manager;
            $agribusiness_sign->picture_back_identity_document_focal_point = $agribusiness_sign->picture_back_identity_document_manager;

            $agribusiness_sign->deleguelastname = $agribusiness_sign->managerlastname;
            $agribusiness_sign->deleguefirstname = $agribusiness_sign->managerfistname;
            $agribusiness_sign->deleguecontact = $agribusiness_sign->phone;
            $agribusiness_sign->delegueemail = $agribusiness_sign->email;
        } else {
            Log::info("inside the else");
            $agribusiness_sign->deleguelastname = $request->deleguelastname;
            $agribusiness_sign->deleguefirstname = $request->deleguefirstname;
            $agribusiness_sign->deleguecontact = $request->deleguecontact;
            $agribusiness_sign->delegueemail = $request->delegueemail;

            $agribusiness_sign->picture_front_identity_document_focal_point = (!empty($request->picture_front_identity_document_focal_point)) ? $request->picture_front_identity_document_focal_point->store('piece-recto-identite-point-focal', 'public') : '';
            $agribusiness_sign->picture_back_identity_document_focal_point = (!empty($request->picture_back_identity_document_focal_point)) ? $request->picture_back_identity_document_focal_point->store('piece-verso-identite-point-focal', 'public') : '';
        }
        //dd($agribusiness_sign);
        if ($agribusiness_sign->save()) {
            Log::info("inside save");
            $user = new User;
            AgribusinessSign::post($user->token(), $agribusiness_sign);

            Mail::send('backend.user.createCooperative', ['data' => $agribusiness_sign->toArray()], function ($message) {
                $message->to(['e.botcheme@panelys.com', 'i.fleifel@panelys.com'])->subject('Demande Création de compte admin coopérative');
            });

            Log::info("after Agribusiness sign");

            return response()->json(['message' => 'votre demande d\'iniation de votre coopérative a bien été enregistré avec succès']);
        } else {
            Log::info("inside else save");
            // return redirect('/sign-up')->with([
            // 	'message' => "Une erreur c'est produite veuillez réessayer",
            // 	'status' => 'error'
            // ]);
            return response()->json(['message' => 'oops ! une erreur s\'est produite']);
        }
    }

    public function signup(SignUpRequest $request)
    {
        //dd($request->all());
        $request->phone = str_replace(' ', '', $request->phone);
        $request->phone_pca = str_replace(' ', '', $request->phone_pca);
        $request->deleguecontact = str_replace(' ', '', $request->deleguecontact);

        Log::info("Gerant phone");
        Log::info($request->phone);
        Log::info("President Phone");
        Log::info($request->phone_pca);
        Log::info("Point Focale Phone");
        Log::info($request->deleguecontact);

        $delegation = Delegation::where('identifier', '=', $request->delegation_id)->first();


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
        $agribusiness_sign->phone_pca = str_replace(' ', '', $request->phone_pca);
        $agribusiness_sign->email_pca = $request->email_pca;
        $agribusiness_sign->picture_front_identity_document_pca = $request->picture_front_identity_document_pca->store('piece-recto-identite-pca', 'public');
        $agribusiness_sign->picture_back_identity_document_pca = (!empty($request->picture_back_identity_document_pca)) ? $request->picture_back_identity_document_pca->store('piece-verso-identite-pca', 'public') : '';

        $agribusiness_sign->phone = $request->phone;
        $agribusiness_sign->address = $request->address;
        $agribusiness_sign->area = $request->area;
        $agribusiness_sign->city = $request->city;
        $agribusiness_sign->email = $request->email;

        $agribusiness_sign->choice_bank = ($request->choice_bank == 'null' || $request->choice_bank == null) ? '[""]' : json_encode($request->choice_bank);
        $agribusiness_sign->certification_id = ($request->certification_id == 'null' || $request->certification_id == null) ? '[""]' : json_encode($request->certification_id);

        $agribusiness_sign->photo_commercial_register = $request->photo_commercial_register->store('commercial-register', 'public');
        $agribusiness_sign->photo_dfe = $request->photo_dfe->store('dfe', 'public');
        $agribusiness_sign->portrait_photo_manager = $request->portrait_photo_manager->store('photo-portrait-manager', 'public');
        $agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
        $agribusiness_sign->picture_front_identity_document_manager = $request->picture_front_identity_document_manager->store('piece-recto-identite-manager', 'public');
        $agribusiness_sign->picture_back_identity_document_manager = (!empty($request->picture_back_identity_document_manager)) ? $request->picture_back_identity_document_manager->store('piece-verso-identite-manager', 'public') : '';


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
        $agribusiness_sign->producers_file = $request->producers_file->store('fichier-producteurs', 'public');
        $agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
        $agribusiness_sign->type_piece_delegue = $request->type_piece_delegue;

        Log::info("before if statement");
        //dd($request->managerAndFocalPoint);
        Log::info($request->managerAndFocalPoint);
        if (!empty($request->managerAndFocalPoint)) {

            $agribusiness_sign->picture_front_identity_document_focal_point = $agribusiness_sign->picture_front_identity_document_manager;
            $agribusiness_sign->picture_back_identity_document_focal_point = $agribusiness_sign->picture_back_identity_document_manager;

            $agribusiness_sign->deleguelastname = $agribusiness_sign->managerlastname;
            $agribusiness_sign->deleguefirstname = $agribusiness_sign->managerfistname;
            $agribusiness_sign->deleguecontact = $agribusiness_sign->phone;
            $agribusiness_sign->delegueemail = $agribusiness_sign->email;
        } else {
            Log::info("inside the else");
            $agribusiness_sign->deleguelastname = $request->deleguelastname;
            $agribusiness_sign->deleguefirstname = $request->deleguefirstname;
            $agribusiness_sign->deleguecontact = $request->deleguecontact;
            $agribusiness_sign->delegueemail = $request->delegueemail;

            $agribusiness_sign->picture_front_identity_document_focal_point = (!empty($request->picture_front_identity_document_focal_point)) ? $request->picture_front_identity_document_focal_point->store('piece-recto-identite-point-focal', 'public') : '';
            $agribusiness_sign->picture_back_identity_document_focal_point = (!empty($request->picture_back_identity_document_focal_point)) ? $request->picture_back_identity_document_focal_point->store('piece-verso-identite-point-focal', 'public') : '';
        }

        //dd($agribusiness_sign);
        if ($agribusiness_sign->save()) {
            $user = new User;
            AgribusinessSign::post($user->token(), $agribusiness_sign);
            Log::info("inside save");

            Mail::send('backend.user.createCooperative', ['data' => $agribusiness_sign->toArray()], function ($message) {
                $message->to(['e.botcheme@panelys.com', 'i.fleifel@panelys.com'])->subject('Demande Création de compte admin coopérative');
            });

            Log::info("after Agribusiness sign");

            return response()->json(['message' => 'votre demande d\'iniation de votre coopérative a bien été enregistré avec succès']);
        } else {
            Log::info("inside else save");
            // return redirect('/sign-up')->with([
            // 	'message' => "Une erreur c'est produite veuillez réessayer",
            // 	'status' => 'error'
            // ]);
            return response()->json(['message' => 'oops ! une erreur s\'est produite']);
        }
    }

    public function signUpFormCoopStepOne(SignupStepOneRequest $request)
    {

        //dd($request);
        /**AJOUT DES DONNEES DANS UN TABLEAU DE SESSION */
        $data['matricule'] = $request->matricule;
        $data['name'] = $request->name;
        $data['sigle'] = $request->sigle;
        $data['delegation_id'] = $request->delegation_id;
        $data['departement'] = $request->departement;
        $data['address'] = $request->address;
        $data['sous_prefecture'] = $request->sous_prefecture;
        $data['area'] = $request->area;
        // $data[''] = $request->only(['photo_commercial_register']);
        if ($request->hasFile('photo_commercial_register')) {
            $fichier = $request->file('photo_commercial_register');
            $fichier->store('commercial-register', 'public'); // Stockage du fichier
            //$data['photo_commercial_register'] = 'fichier-producteurs/' . $fichier->getClientOriginalName();
            $data['photo_commercial_register'] = 'commercial-register/' . $fichier->hashName();
        }
        //$data[''] = $request->only(['photo_dfe']);
        if ($request->hasFile('photo_dfe')) {
            $fichier = $request->file('photo_dfe');
            $fichier->store('dfe', 'public'); // Stockage du fichier
            //$data['photo_dfe'] = 'photo_dfe/' . $fichier->getClientOriginalName();
            $data['photo_dfe'] = 'dfe/' . $fichier->hashName();
        }
        $data['certification_id'] = ($request->certification_id == 'null' || $request->certification_id == null) ? '[""]' : json_encode($request->certification_id);
        $data['choice_bank'] = ($request->choice_bank == 'null' || $request->choice_bank == null) ? '[""]' : json_encode($request->choice_bank);
        $data['sections_number'] = $request->sections_number;
        $data['producers_number'] = $request->producers_number;
        $data['delegue_number'] = $request->delegue_number;
        if ($request->hasFile('producers_file')) {
            $fichier = $request->file('producers_file');
            $fichier->store('fichier-producteurs', 'public'); // Stockage du fichier
            //$data['producers_file'] = 'fichier-producteurs/' . $fichier->getClientOriginalName();
            $data['producers_file'] = 'fichier-producteurs/' . $fichier->hashName();
        }
        $data['step-1'] = 'ok';

        $redisKey = 'formCoop:' . $request->matricule;
        session()->push('keyMatricule', $redisKey, 86400);
        //session()->push('infoCoop', $data, 120);

        Redis::setex($redisKey, 86400, json_encode($data));
        //dd(Redis::get($redisKey));
        //dd(session()->get('infoCoop')[0]);
        //if(!empty(session()->get('infoCoop'))){
        if (!empty(Redis::get($redisKey))) {
            return response()->json(['message' => 'vos  informations connerçant la coopérative a bien été enregistré avec succès vous pouvez passer à l\'étape suivante.']);
        } else {
            return response()->json(['message' => 'oops ! une erreur s\'est produite']);
        }

        /**------------- */
        /*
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
        }*/
    }

    public function signUpFormCoopStepTwo(SignupStepTwoRequest $request)
    {

        Log::info("inn");
        /**------------- */
        //$myRequest = session()->get('infoCoop')[0];



        $redisKey = session()->get('keyMatricule');
        if (is_array($redisKey)) {
            $redisKey = $redisKey[0];
        }



        $myRequest = json_decode(Redis::get($redisKey), true);

        /*
        if (!$myRequest || !is_array($myRequest)) {

            return response()->json([
                'status' => 'error',
                'message' => 'Les données de votre demande sont expirées ou invalides. Veuillez recommencer la procédure.',
                'redirect_url' => route('backend.auth.showSignUpFormCoop-1')
            ], 400);
        }*/

        // Vérification que la donnée existe et contient bien le champ 'matricule'
        if (!is_array($myRequest) || !isset($myRequest['matricule']) || empty($myRequest['matricule'])) {

            return response()->json([
                'status' => 'exists',
                'message' => 'Il existe déjà une demande de création de votre coopérative',
                'redirect_url' => route('backend.auth.login') // Ajoute cette ligne si tu veux rediriger vers la page de connexion
            ], 409);
        }

        $checkMatricule = $myRequest['matricule'];


        // Vérifie si le matricule existe déjà dans AgribusinessSign ou Agribusiness
        if (
            AgribusinessSign::where('matricule', $checkMatricule)->exists() ||
            Agribusiness::where('reference', $checkMatricule)->exists()

        ) {
            return response()->json([
                'status' => 'exists',
                'message' => 'Il existe déjà une demande de création de votre coopérative',
                'redirect_url' => route('backend.auth.login') // Ajoute cette ligne si tu veux rediriger vers la page de connexion
            ], 409);
        }

        /**Cooperative */
        $delegation = Delegation::where('identifier', '=', $myRequest['delegation_id'])->first();
        $agribusiness_sign = new AgribusinessSign;
        $agribusiness_sign->matricule = $myRequest['matricule'];
        $agribusiness_sign->name = $myRequest['name'];
        $agribusiness_sign->sigle = $myRequest['sigle'];
        $agribusiness_sign->delegation_id = $delegation->id;
        $agribusiness_sign->departement = $myRequest['departement'];
        $agribusiness_sign->address = $myRequest['address'];
        $agribusiness_sign->area = $myRequest['area'];
        $agribusiness_sign->photo_commercial_register = $myRequest['photo_commercial_register'];
        $agribusiness_sign->photo_dfe =  $myRequest['photo_dfe'];
        $agribusiness_sign->certification_id = $myRequest['certification_id'];
        $agribusiness_sign->choice_bank =  $myRequest['choice_bank'];
        $agribusiness_sign->sections_number = str_replace(' ', '', $myRequest['sections_number']);
        $agribusiness_sign->producers_number = str_replace(' ', '', $myRequest['producers_number']);
        $agribusiness_sign->delegue_number = str_replace(' ', '', $myRequest['delegue_number']);
        $agribusiness_sign->producers_file = isset($myRequest['producers_file']) ? $myRequest['producers_file'] : '';

        /**PCA */
        $agribusiness_sign->name_pca = $request->name_pca;
        $agribusiness_sign->firstname_pca = $request->firstname_pca;
        $agribusiness_sign->phone_pca = str_replace(' ', '', $request->phone_pca);
        $agribusiness_sign->email_pca = $request->email_pca;
        $agribusiness_sign->picture_front_identity_document_pca = $request->picture_front_identity_document_pca->store('piece-recto-identite-pca', 'public');
        $agribusiness_sign->picture_back_identity_document_pca = (!empty($request->picture_back_identity_document_pca)) ? $request->picture_back_identity_document_pca->store('piece-verso-identite-pca', 'public') : '';

        /**Gerant */

        $agribusiness_sign->managerfistname = $request->managerfistname;
        $agribusiness_sign->managerlastname = $request->managerlastname;
        $agribusiness_sign->phone = str_replace(' ', '', $request->phone);
        $agribusiness_sign->city = $request->city;
        $agribusiness_sign->email = $request->email;
        $agribusiness_sign->portrait_photo_manager = $request->portrait_photo_manager->store('photo-portrait-manager', 'public');
        $agribusiness_sign->type_piece_gerant = $request->type_piece_gerant;
        $agribusiness_sign->picture_front_identity_document_manager = $request->picture_front_identity_document_manager->store('piece-recto-identite-manager', 'public');
        $agribusiness_sign->picture_back_identity_document_manager = (!empty($request->picture_back_identity_document_manager)) ? $request->picture_back_identity_document_manager->store('piece-verso-identite-manager', 'public') : '';




        if ($agribusiness_sign->save()) {
            Log::info("inside save");
            $user = new User;
            AgribusinessSign::post($user->token(), $agribusiness_sign);

            Mail::send('backend.user.createCooperative', ['data' => $agribusiness_sign->toArray()], function ($message) {
                $message->to(['a.nadou@panelys.com', 'e.botcheme@panelys.com', 'i.fleifel@panelys.com', 'c.nguetta@panelys.com'])->subject('Demande Création de compte admin coopérative');
            });

            Log::info("after Agribusiness sign");
            Redis::del($redisKey);

            session()->flush();

            return response()->json(['message' => 'votre demande d\'iniation de votre coopérative a bien été enregistré avec succès']);
        } else {
            Log::info("inside else save");
            // return redirect('/sign-up')->with([
            // 	'message' => "Une erreur c'est produite veuillez réessayer",
            // 	'status' => 'error'
            // ]);
            return response()->json(['message' => 'oops ! une erreur s\'est produite']);
        }
    }


    public function forget(ForgotPasswordRequest $request)
    {
        $user = User::where('email', '=', request('email'))->first();

        if ($user == null) {
            return back()->withInput($request->input())->with([
                'status' => 'error',
                'message' => 'Compte introuvable, veuillez vérifier votre adresse mail ou inscrivez-vous.'
            ]);
        }

        $passwordReset = PasswordReset::updateOrCreate($request->only('email'), [
            'token' => Str::random(60),
            'created_at' => Carbon::now()
        ]);

        $user->notify(new PasswordForgotNotification($user, $passwordReset));

        return redirect('/')->with([
            'status' => 'success',
            'message' => "Un email a été envoyé à {$request->get('email')}, veuillez suivre les instructions
            pour la réinitialisation de votre mot de passe."
        ]);
    }


    public function restore()
    {
        $uppercase = preg_match('@[A-Z]@', request('password'));
        $lowercase = preg_match('@[a-z]@', request('password'));
        $number    = preg_match('@[0-9]@', request('password'));

        if (!$uppercase || !$lowercase || !$number || strlen(request('password')) < 8) {
            return redirect()->back()->with([
                'status' => 'error',
                'message' => 'Le mot de passe doit comporter au moins 8 caractères et doit inclure au moins une lettre majuscule et un chiffre.'
            ]);
        }

        if (request('password') != request('password_confirmation')) {

            return back()->with([
                'status' => 'error',
                'message' => 'Les mot de passe sont differents.'
            ]);
        }

        $passwordReset = PasswordReset::where("token", request('token'))->firstOrFail();
        if (Carbon::now()->diffInHours(Carbon::parse($passwordReset->created_at)) > 24) {
            return back()->with([
                'status' => 'error',
                'message' => 'Compte introuvable, veuillez vérifier votre adresse mail ou inscrivez-vous.'
            ]);
        }


        $user = User::where('email', $passwordReset->email)->firstOrFail();
        $user->update(['password' => bcrypt(request('password'))]);

        PasswordReset::where('email', $user->email)->delete();

        $user->notify(new PasswordResetNotification($user));

        return redirect('/')->with([
            'message' => 'Votre mot de passe a été réinitialisé avec succès.',
            'status' => 'success'
        ]);
    }

    private function accessDenied(Request $request)
    {
        auth()->logout();
        return back()->withInput($request->input())->with([
            'status' => 'error',
            'message' => 'Echec de connexion, vous n\'êtes pas autoriser à vous connecter à cet espace.'
        ]);
    }

    public function ajax_departement(Request $request)
    {
        $delegation_id = $request->input('delegation_id');
        $departements = Departement::where('delegation_id', '=', $delegation_id)->get();
        return response()->json($departements);
    }
}
