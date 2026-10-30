<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\SignupStepOneRequest;
use App\Http\Requests\Auth\SignupStepTwoRequest;
use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Models\CccAgrementState;
use App\Models\Certification;
use App\Models\Delegation;
use App\Models\User;
use App\Services\Signup\CooperativeSignupService;
use App\Services\Signup\DemandeCooperative;
use App\Services\Signup\DemandeCooperativeExistanteException;
use App\Services\Signup\SignupDraftRepository;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * ============================================================================
 *  L'INSCRIPTION D'UNE COOPÉRATIVE, EN DEUX ÉTAPES
 * ============================================================================
 *
 * Une coopérative qui veut rejoindre SETBC remplit un formulaire public (aucune
 * connexion requise : par définition, elle n'a pas encore de compte). Sa demande
 * est enregistrée, puis une équipe la valide manuellement.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI DEUX ÉTAPES, ET POURQUOI C'EST COMPLIQUÉ
 * ----------------------------------------------------------------------------
 *
 * Le formulaire est très long (une trentaine de champs, plusieurs photos de
 * pièces d'identité). On le coupe donc en deux pages :
 *
 *      ÉTAPE 1 : la coopérative     -> matricule, nom, registre de commerce...
 *      ÉTAPE 2 : les personnes      -> gérant, président, pièces d'identité...
 *
 * Entre les deux, il faut bien garder quelque part ce qui a été saisi. On ne peut
 * pas l'enregistrer en base : la demande est incomplète, et l'utilisateur peut
 * très bien fermer son navigateur sans jamais revenir.
 *
 * D'où le BROUILLON : un stockage temporaire qui s'efface tout seul au bout de
 * 24 h. Voir App\Services\Signup\SignupDraftRepository — et remarquez que ce
 * contrôleur n'a AUCUNE idée du fait que ce brouillon vit dans Redis. Il demande
 * juste « range ça », « ressors-moi ça ». C'est volontaire : ça permet de tester
 * tout ce fichier sans serveur Redis.
 *
 * ----------------------------------------------------------------------------
 *  LES DEUX SÉRIES DE MÉTHODES, À NE PAS CONFONDRE
 * ----------------------------------------------------------------------------
 *
 * Les noms se ressemblent beaucoup, attention :
 *
 *      showSignUpFormCoopStepOne / ...StepTwo   -> AFFICHENT la page (requête GET)
 *      signUpFormCoopStepOne     / ...StepTwo   -> REÇOIVENT les données (POST)
 *
 * En clair : les « show... » dessinent le formulaire, les autres traitent ce que
 * l'utilisateur a envoyé en cliquant sur « Valider ».
 */
class CooperativeSignupController extends Controller
{
    /**
     * Clé de session dans laquelle on retient le matricule de l'inscription en cours.
     *
     * C'est le fil qui relie l'étape 1 à l'étape 2 : sans lui, en arrivant à
     * l'étape 2, on ne saurait pas de QUELLE coopérative on parle.
     */
    private const SESSION_MATRICULE = 'signup_matricule';

    /** Matricule de l'inscription en cours, ou null si aucune n'est commencée. */
    private function currentMatricule(): ?string
    {
        return session()->get(self::SESSION_MATRICULE);
    }

    /**
     * Mémorise le matricule de l'inscription en cours.
     *
     * On utilise put() — qui écrit UNE valeur — et non push(), qui empile dans un
     * tableau. Le code d'origine utilisait push() avec un troisième argument censé
     * être une durée de vie de 24 h... sauf que Session::push() ne prend que DEUX
     * arguments. La durée était donc ignorée en silence, et le tableau grossissait
     * à chaque tentative d'inscription sans jamais être vidé.
     *
     * Leçon générale : un argument en trop ne provoque aucune erreur en PHP. Ce
     * genre de bug ne se voit pas — il faut aller lire la signature de la méthode.
     */
    private function rememberMatricule(string $matricule): void
    {
        session()->put(self::SESSION_MATRICULE, $matricule);
    }

    // ========================================================================
    //  DE QUOI REFERMER LE FORMULAIRE — AUJOURD'HUI INUTILISÉ
    // ========================================================================
    //
    // ⚠️ LE FORMULAIRE D'INSCRIPTION EST OUVERT.
    //
    // Il a été fermé un temps, les nouvelles coopératives étant intégrées au
    // Système National de Traçabilité depuis le SIDORE, puis rouvert. Les deux
    // méthodes qui suivent sont ce qu'il reste de cette fermeture : on les garde
    // prêtes, parce que la décision a déjà changé deux fois.
    //
    // La marche à suivre pour refermer est décrite dans routes/web.php, au-dessus
    // des routes concernées. Elle tient en un point : il faut fermer LES QUATRE
    // points d'entrée, les deux GET et les deux POST. Fermer les pages en
    // laissant les POST ouverts ne ferme rien du tout — il suffit de reproduire
    // la requête AJAX pour continuer à créer des coopératives.

    /**
     * Page d'indisponibilité de l'inscription.
     *
     * Contrairement à la méthode suivante, celle-ci est TOUJOURS ROUTÉE
     * (/inscription-indisponible). Sa page reste donc servie, même formulaire
     * ouvert : c'est une adresse qui a pu circuler, et elle explique quoi faire
     * plutôt que de renvoyer une 404.
     */
    public function inscriptionIndisponible()
    {
        return view('backend.auth.signup-unavailable');
    }

    /**
     * Réponse opposée aux POST du formulaire, qui sont appelés en AJAX : le
     * même message, dans la forme JSON que les vues signup-step-* savent lire.
     *
     * ⚠️ AUCUNE ROUTE NE POINTE VERS ELLE aujourd'hui : les deux POST
     * signup-step-* mènent aux vraies méthodes d'étape. Elle n'est pas morte
     * pour autant, elle attend — les deux lignes qui la rebranchent sont en
     * commentaire dans routes/web.php.
     *
     * Elle se branche DIRECTEMENT sur la route, donc sans le FormRequest : c'est
     * délibéré. La validation d'un FormRequest s'exécute AVANT le corps de la
     * méthode ; une garde placée à l'intérieur du contrôleur laisserait donc une
     * soumission mal formée partir vers la redirection de validation sans jamais
     * voir le refus.
     */
    public function inscriptionIndisponiblePost()
    {
        return response()->json([
            'status' => 'unavailable',
            'message' => "Le formulaire d'inscription au Système National de Traçabilité est indisponible. Pour créer votre compte, veuillez finaliser votre demande d'agrément auprès du Conseil du Café-Cacao. Pour toute information complémentaire, contactez la Délégation régionale du Conseil du Café-Cacao dont vous dépendez.",
            'redirect_url' => route('backend.auth.signup-unavailable'),
        ], 403);
    }

    // ========================================================================
    //  ÉTAPE 1
    // ========================================================================

    /** Affiche le formulaire de l'étape 1. */
    public function showSignUpFormCoopStepOne(Request $request)
    {
        // Une inscription est déjà en cours dans cette session : inutile de
        // refaire l'étape 1, on renvoie l'utilisateur là où il s'était arrêté.
        if ($this->currentMatricule() !== null) {
            return redirect("/inscription_");
        }

        return view('backend.auth.signup-step-1', [
            'delegations' => Delegation::all(),
            'certifications' => Certification::orderBy('created_at', 'DESC')->get(),
        ]);
    }

    /**
     * Reçoit les données de l'étape 1 et les met de côté dans le brouillon.
     *
     * Rien n'est encore écrit en base à ce stade : la demande est incomplète.
     *
     * Le type SignupStepOneRequest (au lieu du Request générique) n'est pas un
     * détail : c'est une « Form Request » Laravel, qui valide automatiquement les
     * champs AVANT que cette méthode ne soit appelée. Si la saisie est invalide,
     * on n'entre même jamais ici.
     */
    public function signUpFormCoopStepOne(SignupStepOneRequest $request, SignupDraftRepository $drafts)
    {
        $data['matricule'] = $request->matricule;
        $data['name'] = $request->name;
        $data['sigle'] = $request->sigle;
        $data['delegation_id'] = $request->delegation_id;
        $data['departement'] = $request->departement;
        $data['address'] = $request->address;
        $data['sous_prefecture'] = $request->sous_prefecture;
        $data['area'] = $request->area;

        // Les fichiers ne peuvent PAS être mis dans le brouillon : on n'y range que
        // du texte. On enregistre donc tout de suite le fichier sur le disque, et
        // on ne garde dans le brouillon que son CHEMIN.
        //
        // hashName() donne au fichier un nom aléatoire. C'est important pour la
        // sécurité : garder le nom d'origine laisserait un inconnu choisir un nom
        // de fichier sur notre serveur, ce qui ouvre la porte à des abus.
        if ($request->hasFile('photo_commercial_register')) {
            $fichier = $request->file('photo_commercial_register');
            $fichier->store('commercial-register', 'public');
            $data['photo_commercial_register'] = 'commercial-register/' . $fichier->hashName();
        }

        if ($request->hasFile('photo_dfe')) {
            $fichier = $request->file('photo_dfe');
            $fichier->store('dfe', 'public');
            $data['photo_dfe'] = 'dfe/' . $fichier->hashName();
        }

        // Ces deux champs sont des listes (plusieurs certifications, plusieurs
        // banques). json_encode les transforme en texte pour pouvoir les stocker.
        // La valeur '[""]' est celle que le code d'origine utilisait pour dire
        // « rien de choisi » : on la conserve, la base et les vues s'y attendent.
        $data['certification_id'] = ($request->certification_id == 'null' || $request->certification_id == null) ? '[""]' : json_encode($request->certification_id);
        $data['choice_bank'] = ($request->choice_bank == 'null' || $request->choice_bank == null) ? '[""]' : json_encode($request->choice_bank);

        $data['sections_number'] = $request->sections_number;
        $data['producers_number'] = $request->producers_number;
        $data['delegue_number'] = $request->delegue_number;

        if ($request->hasFile('producers_file')) {
            $fichier = $request->file('producers_file');
            $fichier->store('fichier-producteurs', 'public');
            $data['producers_file'] = 'fichier-producteurs/' . $fichier->hashName();
        }

        $data['step-1'] = 'ok';

        $this->rememberMatricule($request->matricule);

        $drafts->save($request->matricule, $data);

        if ($drafts->exists($request->matricule)) {
            return response()->json(['message' => 'vos  informations connerçant la coopérative a bien été enregistré avec succès vous pouvez passer à l\'étape suivante.']);
        }

        // ⚠️ MÊME PIÈGE QU'À L'ÉTAPE 2 : ce chemin renvoyait un JSON sans code
        // d'erreur, donc un HTTP 200. Or le gestionnaire « success » de l'étape 1
        // ne lit même pas le message : il navigue vers l'étape 2 quoi qu'il arrive.
        // L'utilisateur arrivait donc sur une étape 2 qui, ne trouvant aucun
        // brouillon, le renvoyait aussitôt à l'étape 1 — page vide, saisie perdue,
        // aucune explication. Un aller-retour incompréhensible.
        //
        // On arrive ici quand le brouillon n'a pas pu être rangé : Redis
        // indisponible, le plus souvent. C'est une panne d'infrastructure, elle
        // doit être journalisée et annoncée comme telle.
        Log::error("Brouillon d'inscription non enregistré pour {$request->matricule}");

        return response()->json([
            'status' => 'error',
            'message' => "Vos informations n'ont pas pu être enregistrées. "
                . "Veuillez réessayer dans quelques instants. "
                . "Si le problème persiste, contactez le Conseil du Café-Cacao.",
        ], 500);
    }

    // ========================================================================
    //  ÉTAPE 2
    // ========================================================================

    /**
     * Affiche le formulaire de l'étape 2, pré-rempli avec le brouillon.
     *
     * ⚠️ C'est ici que se cachait un vrai bug. Le JavaScript de l'étape 1
     * naviguait vers « /inscription_?matricule=formCoop:CI-1234 » : il envoyait la
     * CLÉ REDIS en guise de matricule ! Du coup, les deux contrôles ci-dessous
     * cherchaient en base une coopérative dont le matricule serait littéralement
     * « formCoop:CI-1234 » — ce qui n'existe évidemment jamais. Conséquence : une
     * coopérative DÉJÀ inscrite parvenait quand même à remplir le formulaire.
     *
     * Depuis, le préfixe « formCoop: » ne sort plus jamais du dépôt de brouillons,
     * et tout le reste du code ne manipule que le matricule nu.
     */
    public function showSignUpFormCoopStepTwo(Request $request, SignupDraftRepository $drafts)
    {
        $redirectUrl = '/inscription';

        // Le matricule vient soit de l'URL (retour de l'étape 1), soit de la
        // session (l'utilisateur revient sur la page plus tard).
        // Le « ?? » signifie : « si ce qui est à gauche vaut null, prends ce qui
        // est à droite ».
        $matricule = $request->get('matricule') ?? $this->currentMatricule();

        if (is_null($matricule)) {
            return redirect()->to($redirectUrl);
        }

        // Une demande est-elle déjà en attente de validation pour ce matricule ?
        if (AgribusinessSign::where('matricule', $matricule)->exists()) {
            return redirect()->to($redirectUrl);
        }

        // La coopérative est-elle déjà pleinement inscrite sur la plateforme ?
        if (Agribusiness::where('reference', $matricule)->exists()) {
            return redirect()->to($redirectUrl);
        }

        $draft = $drafts->find($matricule);

        // Pas de brouillon : soit l'étape 1 n'a jamais été faite, soit les 24 h
        // sont passées. Dans les deux cas, on repart du début.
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

    /**
     * Reçoit l'étape 2, assemble le brouillon + la nouvelle saisie, et enregistre
     * ENFIN la demande complète en base.
     */
    public function signUpFormCoopStepTwo(
        SignupStepTwoRequest $request,
        SignupDraftRepository $drafts,
        CooperativeSignupService $signups
    ) {
        $matricule = $this->currentMatricule();

        $myRequest = $matricule === null ? null : $drafts->find($matricule);

        // Plus de brouillon exploitable : session expirée, ou 24 h dépassées.
        if (!is_array($myRequest) || !isset($myRequest['matricule']) || empty($myRequest['matricule'])) {
            return response()->json([
                'status' => 'exists',
                'message' => 'Il existe déjà une demande de création de votre coopérative',
                'redirect_url' => route('backend.auth.login')
            ], 409);
        }

        $checkMatricule = $myRequest['matricule'];

        // On revérifie ici, et ce n'est PAS une redite inutile du contrôle fait à
        // l'affichage. Entre le moment où l'utilisateur a ouvert le formulaire et
        // celui où il l'envoie, il a pu se passer plusieurs minutes — et une autre
        // personne a très bien pu inscrire la même coopérative entre-temps.
        //
        // Règle d'or : on ne fait jamais confiance à un contrôle effectué au moment
        // de l'affichage. Seul celui fait au moment de l'écriture protège vraiment.
        if (
            AgribusinessSign::where('matricule', $checkMatricule)->exists() ||
            Agribusiness::where('reference', $checkMatricule)->exists()
        ) {
            return response()->json([
                'status' => 'exists',
                'message' => 'Il existe déjà une demande de création de votre coopérative',
                'redirect_url' => route('backend.auth.login')
            ], 409);
        }

        /** Coopérative : ces informations viennent du BROUILLON (étape 1). */
        $delegation = Delegation::where('identifier', '=', $myRequest['delegation_id'])->first();

        // Les fichiers de l'étape 2 sont rangés ICI, et pas dans le service.
        //
        // C'est volontaire : le service ne sait pas ce qu'est un fichier téléversé,
        // et c'est ce qui lui permet d'être appelé aussi par la commande planifiée
        // de reprise des agréments du Conseil — laquelle ne reçoit pas de
        // formulaire, mais lit des octets sur un partage réseau. Chacun range ses
        // fichiers comme il sait le faire, et ne transmet que le chemin obtenu.
        //
        // Le verso est facultatif (une carte d'identité peut n'avoir qu'un recto
        // exploitable). Sans ce test, on planterait sur un fichier absent.
        // ------------------------------------------------------------------
        //  PIÈCES D'IDENTITÉ : LE CAS « PCA ET GÉRANT À LA FOIS »
        // ------------------------------------------------------------------
        //
        // On range les fichiers du PCA AVANT de composer la demande, parce qu'on
        // peut avoir à s'en resservir deux lignes plus bas.
        //
        // Quand la case est cochée, le gérant et le PCA sont la même personne :
        // sa pièce d'identité a déjà été téléversée dans la partie PCA, et le
        // formulaire masque les champs correspondants du gérant. Le navigateur
        // ne sait pas recopier un fichier d'un champ à l'autre — c'est interdit
        // pour des raisons de sécurité — donc c'est ici que la reprise se fait.
        //
        // On réutilise le CHEMIN déjà obtenu plutôt que de stocker le fichier une
        // seconde fois : même personne, même pièce, aucune raison d'en garder
        // deux copies sur le disque.
        $estAussiLePca = $request->estAussiLePca();

        $rectoPca = $request->picture_front_identity_document_pca->store('piece-recto-identite-pca', 'public');
        $versoPca = (!empty($request->picture_back_identity_document_pca))
            ? $request->picture_back_identity_document_pca->store('piece-verso-identite-pca', 'public')
            : '';

        if ($estAussiLePca) {
            $typePieceGerant = $request->type_piece_pca;
            $rectoGerant = $rectoPca;
            $versoGerant = $versoPca;
        } else {
            $typePieceGerant = $request->type_piece_gerant;
            $rectoGerant = $request->picture_front_identity_document_manager->store('piece-recto-identite-manager', 'public');
            $versoGerant = (!empty($request->picture_back_identity_document_manager))
                ? $request->picture_back_identity_document_manager->store('piece-verso-identite-manager', 'public')
                : '';
        }

        $demande = new DemandeCooperative([
            'matricule' => $myRequest['matricule'],
            'name' => $myRequest['name'],
            'sigle' => $myRequest['sigle'],
            'delegation_id' => $delegation->id,
            'departement' => $myRequest['departement'],
            'address' => $myRequest['address'],
            'area' => $myRequest['area'],
            // Saisie à l'étape 1, ce champ n'arrivait jusqu'ici nulle part : la
            // table attendait un `sub_prefecture_id` (un entier vers
            // `sub_prefectures`) là où le formulaire demande du texte libre. La
            // colonne accueille désormais le libellé tel qu'il a été saisi.
            //
            // Le « ?? '' » couvre les brouillons commencés AVANT ce changement :
            // ils peuvent encore être en cours de validité (24 h) et ne contiennent
            // pas la clé. Sans lui, ces inscriptions-là planteraient.
            'sub_prefecture' => $myRequest['sous_prefecture'] ?? '',
            'photo_commercial_register' => $myRequest['photo_commercial_register'],
            'photo_dfe' => $myRequest['photo_dfe'],
            'certification_id' => $myRequest['certification_id'],
            'choice_bank' => $myRequest['choice_bank'],
            // str_replace(' ', '', ...) retire les espaces : les utilisateurs tapent
            // volontiers « 1 500 » là où la base attend un nombre.
            'sections_number' => str_replace(' ', '', $myRequest['sections_number']),
            'producers_number' => str_replace(' ', '', $myRequest['producers_number']),
            'delegue_number' => str_replace(' ', '', $myRequest['delegue_number']),
            'producers_file' => isset($myRequest['producers_file']) ? $myRequest['producers_file'] : '',

            /** PCA (président du conseil d'administration) : saisi à l'étape 2. */
            'name_pca' => $request->name_pca,
            'firstname_pca' => $request->firstname_pca,
            'phone_pca' => str_replace(' ', '', $request->phone_pca),
            'email_pca' => $request->email_pca,
            'picture_front_identity_document_pca' => $rectoPca,
            'picture_back_identity_document_pca' => $versoPca,

            /** Gérant : saisi à l'étape 2. */
            'managerfistname' => $request->managerfistname,
            'managerlastname' => $request->managerlastname,
            'phone' => str_replace(' ', '', $request->phone),
            // 'city' n'est PAS retiré par erreur : aucun champ de ce nom n'existe
            // dans l'une ou l'autre page du formulaire. $request->city valait donc
            // toujours null. DemandeCooperative laisse la colonne à sa valeur par
            // défaut, ce qui est plus honnête qu'un null venu d'un champ fantôme.
            'email' => $request->email,
            'portrait_photo_manager' => $request->portrait_photo_manager->store('photo-portrait-manager', 'public'),
            'type_piece_gerant' => $typePieceGerant,
            'picture_front_identity_document_manager' => $rectoGerant,
            'picture_back_identity_document_manager' => $versoGerant,

            'origine' => DemandeCooperative::ORIGINE_FORMULAIRE,
        ]);

        try {
            $signups->enregistrerDemande($demande);
        } catch (DemandeCooperativeExistanteException $e) {
            // Quelqu'un a inscrit la même coopérative pendant que celui-ci
            // remplissait l'étape 2. Le service revérifie au moment de l'écriture,
            // ce qui est le seul contrôle qui protège vraiment.
            return response()->json([
                'status' => 'exists',
                'message' => 'Il existe déjà une demande de création de votre coopérative',
                'redirect_url' => route('backend.auth.login')
            ], 409);
        } catch (RuntimeException $e) {
            // ⚠️ CE BLOC A DÉJÀ MENTI A L'UTILISATEUR. Il renvoyait un JSON sans
            // code d'erreur, donc un HTTP 200 — que le JavaScript de la page
            // traite comme une réussite. Résultat : la cooperative voyait
            // « La demande a bien été enregistrée », était redirigée vers le site
            // du Conseil, et RIEN n'avait été écrit. Ni elle ni le Conseil ne
            // pouvaient s'en apercevoir.
            //
            // La portée est plus large qu'un simple echec de save() :
            // QueryException hérite de PDOException, qui hérite de
            // RuntimeException. N'IMPORTE QUELLE erreur de base de données passe
            // donc par ici — y compris celles qui ne se produisent qu'en
            // production, où le moteur est SQL Server et non MySQL.
            //
            // On journalise, parce que l'exception était jusqu'ici avalée sans
            // laisser la moindre trace : aucune alerte, aucun journal, rien à
            // analyser après coup.
            Log::error("Échec d'enregistrement de la demande {$checkMatricule}", [
                'exception' => $e,
            ]);

            // 500 : le gestionnaire « error » du formulaire prend le relais et
            // annonce clairement que la demande n'est PAS passée.
            return response()->json([
                'status' => 'error',
                'message' => "Votre demande n'a pas pu être enregistrée. "
                    . "Aucune donnée n'a été perdue : vous pouvez réessayer dans quelques instants. "
                    . "Si le problème persiste, contactez le Conseil du Café-Cacao.",
            ], 500);
        }

        // La demande est enregistrée : le brouillon n'a plus de raison d'être.
        $drafts->delete($matricule);

        // On vide la session pour que l'utilisateur reparte d'une page propre et ne
        // puisse pas renvoyer le formulaire une seconde fois par mégarde.
        session()->flush();

        return response()->json(['message' => 'votre demande d\'iniation de votre coopérative a bien été enregistré avec succès']);
    }

    /**
     * Retour à l'étape 1 pour corriger ce qui a été saisi.
     *
     * Sans cette porte, une faute de frappe à l'étape 1 était définitive :
     * /inscription renvoie vers l'étape 2 dès qu'une inscription est en cours
     * dans la session, et l'étape 2 n'avait aucun lien de retour.
     *
     * On ne peut pas simplement « revenir en arrière » : il faut ÉGALEMENT jeter
     * le brouillon. Sinon, en retapant le même matricule, la page d'étape 1
     * retrouverait le brouillon (via /api/checkSession) et renverrait aussitôt
     * l'utilisateur à l'étape 2 — retour à la case départ.
     *
     * Le texte déjà saisi est rendu au formulaire avec withInput() : les champs
     * de la vue lisent old(), ils se rempliront tout seuls. Les FICHIERS, eux,
     * sont à fournir de nouveau — un navigateur n'accepte pas qu'on remplisse un
     * champ fichier à sa place.
     *
     * Seul le brouillon de CETTE session est touché : le matricule vient de la
     * session, jamais de la requête.
     */
    public function modifierEtapeUn(SignupDraftRepository $drafts)
    {
        $matricule = $this->currentMatricule();
        $saisie = [];

        if ($matricule !== null) {
            $saisie = array_intersect_key($drafts->find($matricule) ?? [], array_flip([
                'matricule', 'name', 'sigle', 'delegation_id', 'departement', 'sous_prefecture',
                'area', 'address', 'sections_number', 'producers_number', 'delegue_number',
            ]));

            $drafts->delete($matricule);
            session()->forget(self::SESSION_MATRICULE);
        }

        return redirect('/inscription')->withInput($saisie);
    }

    /**
     * Appelée en AJAX par l'étape 1 : l'utilisateur revient sur un matricule déjà
     * commencé, on le remet simplement en session.
     */
    public function checkMatricule(Request $request)
    {
        $this->rememberMatricule($request->matricule);

        return response()->json(['message' => 'renseigner a nouveau le formulaire.']);
    }

    // ========================================================================
    //  REJET D'UNE DEMANDE (réservé à l'administration)
    // ========================================================================

    /**
     * Rejette une demande d'inscription : la supprime et prévient la coopérative.
     *
     * ⚠️ CETTE MÉTHODE PORTAIT DEUX FAILLES, TOUTES DEUX CORRIGÉES :
     *
     * 1. Elle répondait à une requête GET. Or une action DESTRUCTRICE ne doit
     *    JAMAIS être en GET. Pourquoi ? Parce qu'un GET se déclenche par une
     *    simple visite d'URL — il suffisait de glisser
     *        <img src="https://.../cooperative/rejet?phone=...&raison=x">
     *    dans un e-mail ou une page web : le navigateur d'un administrateur
     *    connecté chargeait « l'image », et la coopérative était supprimée à son
     *    insu. C'est une attaque classique, appelée CSRF. Laravel protège
     *    automatiquement les requêtes POST contre ça — mais pas les GET.
     *
     * 2. Elle ne vérifiait AUCUN rôle : n'importe quel utilisateur connecté, y
     *    compris un simple agent de coopérative, pouvait supprimer la demande
     *    d'une autre coopérative.
     */
    /**
     * Retient qu'un humain a rejeté une demande issue du référentiel du Conseil.
     *
     * Sans trace, la reprise automatique recréerait le dossier au passage
     * suivant : l'agrément reste approuvé chez le Conseil, et la ligne
     * `agribusiness_signs` vient d'être supprimée.
     *
     * Le try/catch est délibéré : ce marquage est important, mais il ne doit
     * jamais empêcher un administrateur de rejeter une demande. En cas d'échec,
     * on journalise — le pire scénario est une demande recréée, visible et
     * rejetable à nouveau, pas un rejet impossible.
     */
    private function consignerLeRejetCoteConseil(AgribusinessSign $agribusiness_sign, string $raison): void
    {
        if ($agribusiness_sign->origine !== DemandeCooperative::ORIGINE_CCC) {
            return;
        }

        try {
            $ligne = CccAgrementState::find($agribusiness_sign->ccc_agrement_id);

            if ($ligne === null) {
                return;
            }

            $ligne->fill([
                'etat' => CccAgrementState::ETAT_REJETEE_BO,
                'motif' => substr('rejet BO : '.$raison, 0, 100),
                'traite_le' => now(),
            ])->save();
        } catch (\Throwable $e) {
            Log::error('Rejet coopérative : miroir CCC non mis à jour', [
                'matricule' => $agribusiness_sign->matricule,
                'ccc_agrement_id' => $agribusiness_sign->ccc_agrement_id,
                'erreur' => $e->getMessage(),
            ]);
        }
    }

    public function reject(Request $request)
    {
        $user = auth()->user();

        // abort_unless(condition, 403) = « si la condition est fausse, arrête tout
        // et renvoie une erreur 403 (Interdit) ». C'est la première chose faite
        // dans la méthode : on ne travaille jamais avant d'avoir vérifié le droit.
        abort_unless($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent(), 403);

        $validator = Validator::make($request->all(), [
            'phone' => 'required|numeric',
            'raison' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 400);
        }

        $phone = $request->get('phone');
        $raison = $request->get('raison');

        // On cherche la demande par le téléphone du président, puis, à défaut, par
        // celui de la coopérative : selon le formulaire d'origine, l'un ou l'autre
        // peut avoir été renseigné.
        $agribusiness_sign = AgribusinessSign::where('phone_pca', $phone)->first();

        if (is_null($agribusiness_sign)) {
            $agribusiness_sign = AgribusinessSign::where('phone', $phone)->first();
        }

        if (is_null($agribusiness_sign)) {
            return response()->json(['errors' => "Cooperative not found with phone: $phone"], 400);
        }

        $data = $agribusiness_sign->toArray();
        $data['raison'] = $raison;

        // Destinataires : l'équipe interne (config) + la coopérative elle-même, qui
        // doit évidemment savoir pourquoi sa demande a été refusée.
        $destinataires = array_merge(
            config('setbc.notifications.cooperative_reject'),
            [$agribusiness_sign->email]
        );

        // ⚠️ L'e-mail est envoyé AVANT la suppression, et ce n'est pas un hasard :
        // une fois la ligne supprimée, on n'aurait plus l'adresse à qui écrire.
        Mail::send('emails.others.rejetCooperative', ['data' => $data], function ($message) use ($destinataires, $agribusiness_sign) {
            $message->to($destinataires)
                ->subject('SETBC - NON CONFORMITE DES COOPERATIVES :   ' . $agribusiness_sign->sigle);
        });

        $sigle = $agribusiness_sign->sigle;

        // ⚠️ AVANT de supprimer : si cette demande venait du référentiel du
        // Conseil, il faut le CONSIGNER dans la table miroir.
        //
        // Sans cela, le rejet ne tiendrait pas. La suppression efface la ligne
        // `agribusiness_signs`, mais l'agrément, lui, reste « approuvé » chez le
        // Conseil : au passage suivant, la commande ccc:import-agrements
        // constaterait une coopérative agréée sans demande ni compte, et
        // recréerait fidèlement le dossier qu'un humain vient d'écarter. Puis
        // encore, toutes les heures, indéfiniment.
        //
        // Le miroir est donc la seule mémoire de cette décision humaine.
        $this->consignerLeRejetCoteConseil($agribusiness_sign, $raison);

        $agribusiness_sign->delete();

        return response()->json(['message' => "Cooperative: $sigle is deleted!"], 200);
    }
}
