<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\Auth\PasswordPolicy;
use App\Services\Auth\UserAccessRevoker;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\View\Factory;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Hash;
use App\Models\User;

class UserController extends Controller
{

    /**
     * @return Application|Factory|View
     * @throws AuthorizationException
     */

    /**
     * Règles de l'écran « Paramètres » (users/parametres).
     *
     * Seuls le nom et les prénoms sont modifiables par l'utilisateur lui-même.
     * Le nom d'utilisateur et le téléphone sont affichés en lecture seule, mais
     * un « readonly » ne protège que dans le navigateur : ils ne sont donc ni
     * validés ni lus ici (voir update_settings).
     */
    protected $rules = [
        'lastname' => 'required|string',
        'firstname' => 'required|string',
    ];

    /**
     * Ici, plus de « min:8 » sur le nouveau mot de passe : sa solidité est jugée
     * par PasswordPolicy, et par elle seule (voir update_password plus bas).
     *
     * Les deux autres champs gardent leur « min:8 » : ce n'est pas une règle de
     * solidité, juste un garde-fou de saisie — un ancien mot de passe de trois
     * caractères ne peut de toute façon correspondre à rien.
     */
    protected $rules_password = [
        'password' => 'required',
        'older_password' => 'required|min:8',
        'password_confirmation' => 'required|min:8',
    ];

    public function index()
    {
        $this->authorize('USER LISTE');


        return view('backend.user.index');
    }

    public function settings()
    {

        $user = auth()->user();
        return view('backend.user.settings', compact('user'));
    }


    public function password()
    {
        $user = auth()->user();
        return view('backend.user.acces', compact('user'));
    }


    public function update_settings(Request $request)
    {

        $this->validate($request, $this->rules);

        $user = auth()->user();

        $user->lastname = $request->lastname;
        $user->firstname = $request->firstname;

        // Le nom d'utilisateur (identifiant de connexion) et le téléphone (OTP,
        // SMS) ne sont jamais repris de la requête : le champ « readonly » de la
        // vue se retire en deux clics dans l'inspecteur du navigateur.

        if ($user->update()) {
            return redirect()->back()->with('message', 'Paramètres modifier avec succès');
        } else {
            return redirect()->back()->with('error', 'Echec de la modification veuillez réessayer');
        }
    }

    /**
     * Changement de mot de passe depuis l'écran « Accès » (users/acces).
     *
     * ------------------------------------------------------------------------
     *  CE QUI SE TROUVAIT ICI, ET POURQUOI ON L'A ENLEVÉ
     * ------------------------------------------------------------------------
     *
     * Cet écran appliquait la BONNE règle, mais avec sa propre copie du code : le
     * même preg_match recopié à la main, mot pour mot, qu'ailleurs dans
     * l'application. Il ne s'agissait donc pas d'un bug — mais d'une bombe à
     * retardement. Le jour où l'on durcit la politique, on la durcit à un endroit,
     * on oublie les copies, et les règles divergent. C'est très exactement ainsi
     * que l'application s'est retrouvée avec quatre politiques contradictoires.
     *
     * La règle vit désormais à UN SEUL endroit : App\Services\Auth\PasswordPolicy.
     * On la lui demande, on ne la réécrit pas.
     *
     * ------------------------------------------------------------------------
     *  LE PIÈGE QU'ON A TROUVÉ AU PASSAGE : « strlen($password) < $request->char »
     * ------------------------------------------------------------------------
     *
     * La longueur minimale n'était pas écrite dans le code : elle était LUE DANS
     * LA REQUÊTE. Le formulaire postait un champ caché « char » valant 8, et le
     * contrôleur lui faisait confiance.
     *
     * Un champ caché n'a pourtant rien de caché : il suffit d'ouvrir les outils du
     * navigateur pour le renvoyer à 0. La longueur minimale était donc, sur le
     * papier, dictée par le client — c'est-à-dire par la personne qu'on cherche
     * justement à contraindre. Une règle de sécurité que l'attaquant peut choisir
     * lui-même n'est pas une règle de sécurité.
     *
     * En pratique, le « min:8 » du validateur, juste derrière, rattrapait le coup :
     * ce n'était pas exploitable. Mais le trou était bouché PAR ACCIDENT. Le champ
     * « char » a été supprimé (ici comme dans la vue) : la longueur est maintenant
     * une constante du serveur, PasswordPolicy::MIN_LENGTH. Un test le vérifie en
     * postant char=0, comme le ferait un attaquant.
     */
    public function update_password(Request $request, PasswordPolicy $policy, UserAccessRevoker $revoker)
    {
        if (! $policy->isValid($request->password)) {
            return redirect()->back()->with('error', PasswordPolicy::MESSAGE);
        }

        $this->validate($request, $this->rules_password);

        $user = auth()->user();

        if (Hash::check($request->older_password, $user->password)) {

            if (isset($request->password) && !empty($request->password_confirmation) && $request->password == $request->password_confirmation) {
                $user->password = bcrypt($request->password);
                // Comme les deux autres écrans : c'est cette date qui décide s'il
                // faut faire changer le mot de passe.
                $user->last_password_change_date = now();
            } else {
                return redirect()->back()->with('error', "Echec de la confirmation du mot de passe");
            }
        } else {
            return redirect()->back()->with('error', "Echec de la modification l'ancien mot de passe ne correspond pas");
        }


        // Une seule transaction : pas de nouveau mot de passe enregistré si la
        // coupure des jetons échoue.
        $ok = \Illuminate\Support\Facades\DB::transaction(function () use ($user, $revoker) {
            if (! $user->update()) {
                return false;
            }

            // Un jeton mobile volé ne redemande jamais le mot de passe : il tombe
            // avec l'ancien. Ce navigateur-ci reste connecté.
            $revoker->revokeApiTokens($user);

            return true;
        });

        if ($ok) {
            return redirect()->back()->with('message', 'Paramètres modifier avec succès');
        } else {
            return redirect()->back()->with('error', 'Echec de la modification veuillez réessayer');
        }
    }


    /**
     * ============================================================================
     *  ACTIVER / DÉSACTIVER UN COMPTE
     * ============================================================================
     *
     * ⚠️ **CETTE MÉTHODE N'AVAIT AUCUN CONTRÔLE D'ACCÈS.** Ni `authorize()`, ni
     * vérification de rôle : « GET /users/{user}/status » basculait l'état de
     * N'IMPORTE QUEL compte pour N'IMPORTE QUEL utilisateur connecté qui en
     * devinait l'adresse — y compris un délégué sur le compte d'un
     * administrateur. Le seul obstacle était l'absence de bouton à l'écran, ce
     * qui n'est pas un obstacle : l'adresse se lit dans le HTML de n'importe
     * quelle page qui l'affiche.
     *
     * ⚠️ **LE DROIT REQUIS DÉPEND DE LA CIBLE, PAS DE LA PAGE D'OÙ L'ON VIENT.**
     * C'est ce qui rend la règle tenable : désactiver un gestionnaire de
     * chargements demande « ADG EDITION », désactiver un délégué « DELEGUE
     * EDITION », et ainsi de suite. Le Conseil perd ainsi la main sur les
     * gestionnaires de chargements (voir BoCccPermissionSeeder) sans que
     * personne d'autre ne perde quoi que ce soit.
     *
     * ⚠️ La liste ÉCHOUE FERMÉ : un type de compte qui n'y figure pas exige
     * « USER EDITION », le droit d'administration générale. Ajouter un nouveau
     * type d'utilisateur ne doit pas ouvrir une porte par omission.
     */
    public function status(User $user)
    {
        $this->refuserSiInterdit($user);

        // Vérifier si l'utilisateur est un délégué
        if ($user->type === 'DELEGUE') {
            // Vérifier si le délégué a un solde supérieur à 0
            $solde = $user->getSoldeByUser();
            if ($solde && isset($solde->object) && count($solde->object) > 0) {
                foreach ($solde->object as $data) {
                    $balance = (float) $data->balance;
                    if ($balance > 0) {
                        return redirect()->back()->with('error', 'Cet utilisateur a un solde supérieur à 0 et ne peut pas être désactivé');
                    }
                }
            }
        }

        $user->is_active = $user->is_active == 0 ? 1 : 0;
        $user->first_activation = 1;
        $user->update();

        return redirect()->back();
    }

    /**
     * ============================================================================
     *  🔐 QUI PEUT ADMINISTRER CE COMPTE
     * ============================================================================
     *
     * Deux règles, et la première est celle que le Conseil a demandée.
     *
     * ----------------------------------------------------------------------------
     *  1. UN GESTIONNAIRE DE CHARGEMENTS EXIGE « ADG EDITION », ET RIEN D'AUTRE
     * ----------------------------------------------------------------------------
     *
     * ⚠️ **PAS D'ÉQUIVALENCE AVEC « USER EDITION » ICI, ET C'EST TOUT L'OBJET.**
     * Le droit d'administration générale est très largement distribué ; s'il
     * valait ouverture sur les ADG, retirer « ADG EDITION » au Conseil ne
     * changerait rien du tout. La demande est explicite : le Conseil ne doit
     * pouvoir ni modifier ni désactiver un gestionnaire de chargements.
     *
     * ⚠️ Conséquence à connaître : un profil qui n'a QUE « USER EDITION » — le
     * DÉVELOPPEUR en base de développement — perdrait cet accès. Le seeder
     * BoCccPermissionSeeder lui accorde donc « ADG EDITION » explicitement. Si un
     * autre profil doit garder la main sur les ADG, c'est là qu'il faut
     * l'ajouter, pas ici.
     *
     * ----------------------------------------------------------------------------
     *  2. LES AUTRES COMPTES : LE DROIT DE LEUR MÉTIER, OU CELUI D'ADMINISTRATION
     * ----------------------------------------------------------------------------
     *
     * ⚠️ **LES DROITS RECOPIENT EXACTEMENT CE QUE LES ÉCRANS EXIGENT DÉJÀ POUR
     * AFFICHER LE BOUTON.** Ce n'est pas une harmonisation : c'est la seule façon
     * de fermer la porte sans retirer un accès à quelqu'un qui l'a aujourd'hui.
     *
     * D'où la bizarrerie assumée du PISTEUR, qui demande « DELEGUE EDITION » et
     * non « PISTEUR EDITION » : c'est ce que teste Pisteur\PisteurTable pour
     * afficher « Désactiver ». Exiger ici « PISTEUR EDITION » couperait l'accès
     * aux profils DELEGATION, qui ne portent que le premier. Corriger cette
     * bizarrerie est une décision métier, pas un effet de bord d'un correctif de
     * sécurité.
     *
     * « USER EDITION » reste accepté en alternative parce que l'écran
     * d'administration des utilisateurs, lui, ne demande que celui-là — et
     * permet d'atteindre n'importe quel compte.
     *
     * ⚠️ La liste ÉCHOUE FERMÉ : un type de compte absent exige « USER EDITION ».
     * Ajouter un nouveau type d'utilisateur ne doit pas ouvrir une porte par
     * omission.
     */
    private function refuserSiInterdit(User $cible): void
    {
        $type = strtoupper((string) $cible->type);

        if ($type === 'ADG') {
            $this->authorize('ADG EDITION');

            return;
        }

        $droits = [
            'DELEGUE' => 'DELEGUE EDITION',
            // ⚠️ Volontaire : c'est le droit que teste l'écran des pisteurs.
            'PISTEUR' => 'DELEGUE EDITION',
            'MAGASINIER' => 'MAGASINIER EDITION',
        ];

        $droitDuMetier = $droits[$type] ?? null;

        if ($droitDuMetier && Gate::allows($droitDuMetier)) {
            return;
        }

        $this->authorize('USER EDITION');
    }

    public function checkBalance(User $user)
    {
        // Vérifier si l'utilisateur est un délégué
        if ($user->type === 'DELEGUE') {
            // Vérifier le solde du délégué
            $solde = $user->getSoldeByUser();
            if ($solde && isset($solde->object) && count($solde->object) > 0) {
                foreach ($solde->object as $data) {
                    $balance = (float) $data->balance;
                    if ($balance > 0) {
                        return response()->json([
                            'has_balance' => true,
                            'balance' => $balance,
                            'message' => 'Le délégué a un solde supérieur à 0'
                        ]);
                    }
                }
            }
        }

        return response()->json([
            'has_balance' => false,
            'balance' => 0,
            'message' => 'Le solde du délégué est acceptable pour la désactivation'
        ]);
    }

    public function reclamation($delegueId)
    {

        return view('backend.delegue.reclamation', ['delegueId' => $delegueId]);
    }
}
