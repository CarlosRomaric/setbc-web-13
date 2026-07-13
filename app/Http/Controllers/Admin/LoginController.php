<?php

namespace App\Http\Controllers\Admin;

use Carbon\Carbon;
use App\Models\User;
use App\Models\Delegation;
use App\Models\Departement;
use Illuminate\Support\Str;
use App\Models\Agribusiness;
use Illuminate\Http\Request;
use App\Models\Certification;
use App\Models\PasswordReset;
use App\Models\AgribusinessSign;
use App\Http\Controllers\Controller;
use App\Services\Auth\LoginGuard;
use App\Services\Auth\CredentialResolver;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use App\Http\Requests\Auth\LoginRequest;
use Illuminate\Support\Facades\Validator;
use App\Http\Controllers\Tools\ThrottlesLogins;
use App\Http\Controllers\Tools\CredentialsTrait;
use App\Http\Requests\Auth\SignupStepOneRequest;
use App\Http\Requests\Auth\SignupStepTwoRequest;
use App\Http\Requests\Password\ForgotPasswordRequest;
use App\Notifications\Password\PasswordResetNotification;
use App\Notifications\Password\PasswordForgotNotification;

class LoginController extends Controller
{
    use CredentialsTrait, ThrottlesLogins;

    /** Clé de session portant le matricule de l'inscription en cours. */
    private const SESSION_MATRICULE = 'signup_matricule';

    public $maxAttempts = 5;

    public $decayMinutes = 1;

    public function showLoginForm()
    {
        return view('backend.auth.login');
    }

    public function showForgetForm()
    {
        return view('backend.auth.forget');
    }

    /** Matricule de l'inscription en cours, mémorisé en session entre les 2 étapes. */
    private function currentMatricule(): ?string
    {
        return session()->get(self::SESSION_MATRICULE);
    }

    private function rememberMatricule(string $matricule): void
    {
        // put (valeur unique) et non push : push empilait un tableau qui n'était
        // jamais purgé, et son 3e argument « 86400 » n'existe pas — Session::push()
        // n'en prend que deux, la durée de vie était donc silencieusement ignorée.
        session()->put(self::SESSION_MATRICULE, $matricule);
    }

    public function showSignUpFormCoopStepOne(Request $request)
    {
        if ($this->currentMatricule() !== null) {
            return redirect("/inscription_");
        }

        return view('backend.auth.signup-step-1', ['delegations' => Delegation::all(), 'certifications' => Certification::orderBy('created_at', 'DESC')->get()]);
    }

    public function showSignUpFormCoopStepTwo(Request $request, SignupDraftRepository $drafts)
    {
        $redirectUrl = '/inscription';

        $matricule = $request->get('matricule') ?? $this->currentMatricule();

        if (is_null($matricule)) {
            return redirect()->to($redirectUrl);
        }

        // La coopérative a-t-elle déjà une demande, ou existe-t-elle déjà ?
        // Ces deux contrôles étaient inopérants : le matricule arrivait préfixé
        // (« formCoop:XXX ») et ne pouvait donc jamais correspondre en base.
        if (AgribusinessSign::where('matricule', $matricule)->exists()) {
            return redirect()->to($redirectUrl);
        }

        if (Agribusiness::where('reference', $matricule)->exists()) {
            return redirect()->to($redirectUrl);
        }

        $draft = $drafts->find($matricule);

        if (empty($draft)) {
            return redirect()->to($redirectUrl);
        }

        $this->rememberMatricule($matricule);

        return view('backend.auth.signup-step-2', [
            'delegations' => Delegation::all(),
            'certifications' => Certification::all(),
            'myRequest' => $draft,
        ]);
    }

    public function reject(Request $request)
    {
        // L'action est destructrice (suppression + mail) : elle était ouverte à tout
        // utilisateur connecté, quel que soit son rôle.
        $user = auth()->user();

        abort_unless($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent(), 403);

        $rules = [
            'phone' => 'required|numeric',
            'raison' => 'required|string',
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




    public function login(LoginRequest $request, LoginGuard $guard, CredentialResolver $credentials)
    {
        if ($this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        $identifiants = $credentials->resolve($request->get('login'), $request->get('password'));

        if (! auth()->attempt($identifiants, $request->has('remember_me'))) {
            return $this->failedLogin($request);
        }

        // La première activation court-circuite les règles d'accès.
        if (auth()->user()->first_activation) {
            return redirect()->route('backend.auth.changePassword');
        }

        $denial = $guard->denialFor(auth()->user());

        if ($denial !== null) {
            return $this->accessDenied($request, $denial->message());
        }

        $this->clearLoginAttempts($request);

        return redirect()->route('backend.dashboard');
    }

    /** Échec d'authentification : on incrémente le compteur et on annonce le quota restant. */
    private function failedLogin(Request $request)
    {
        $this->incrementLoginAttempts($request);

        $restantes = $this->maxAttempts - $this->countLoginAttempts($request);

        return back()->withInput($request->input())->with([
            'status' => 'error',
            'message' => "Echec de connexion. \n" .
                "Veuillez vérifier vos informations et réessayez. \n" .
                ($restantes > 0
                    ? "Il vous reste " . ($restantes === 1
                        ? "une tentative"
                        : "$restantes tentatives") . " avant le blocage de votre compte."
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
        $this->rememberMatricule($request->matricule);

        return response()->json(['message' => 'renseigner a nouveau le formulaire.']);
    }

    public function signUpFormCoopStepOne(SignupStepOneRequest $request, SignupDraftRepository $drafts)
    {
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

        $this->rememberMatricule($request->matricule);

        $drafts->save($request->matricule, $data);

        if ($drafts->exists($request->matricule)) {
            return response()->json(['message' => 'vos  informations connerçant la coopérative a bien été enregistré avec succès vous pouvez passer à l\'étape suivante.']);
        } else {
            return response()->json(['message' => 'oops ! une erreur s\'est produite']);
        }
    }

    public function signUpFormCoopStepTwo(SignupStepTwoRequest $request, SignupDraftRepository $drafts)
    {
        $matricule = $this->currentMatricule();

        $myRequest = $matricule === null ? null : $drafts->find($matricule);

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
            $user = new User;
            AgribusinessSign::post($user->token(), $agribusiness_sign);

            Mail::send('backend.user.createCooperative', ['data' => $agribusiness_sign->toArray()], function ($message) {
                $message->to(['a.nadou@panelys.com', 'e.botcheme@panelys.com', 'i.fleifel@panelys.com', 'c.nguetta@panelys.com'])->subject('Demande Création de compte admin coopérative');
            });

            $drafts->delete($matricule);

            session()->flush();

            return response()->json(['message' => 'votre demande d\'iniation de votre coopérative a bien été enregistré avec succès']);
        } else {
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

    /** Déconnecte l'utilisateur et prépare le retour au formulaire avec le motif du refus. */
    private function accessDenied(Request $request, string $message)
    {
        auth()->logout();

        return back()->withInput($request->input())->with([
            'status' => 'error',
            'message' => $message,
        ]);
    }

    public function ajax_departement(Request $request)
    {
        $delegation_id = $request->input('delegation_id');
        $departements = Departement::where('delegation_id', '=', $delegation_id)->get();
        return response()->json($departements);
    }
}
