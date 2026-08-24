<?php

namespace App\Services\Signup;

use App\Models\Agribusiness;
use App\Models\AgribusinessSign;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

/**
 * ============================================================================
 *  LE SEUL ENDROIT OÙ S'ÉCRIT UNE DEMANDE DE CRÉATION DE COOPÉRATIVE
 * ============================================================================
 *
 * Ce service fait exactement trois choses, dans cet ordre :
 *
 *      1. écrire la ligne dans `agribusiness_signs` ;
 *      2. prévenir Panelys (« initCoopCreation ») ;
 *      3. prévenir l'équipe par email qu'un dossier est à examiner.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI CE CODE A QUITTÉ LE CONTRÔLEUR
 * ----------------------------------------------------------------------------
 *
 * Il y a désormais deux façons d'obtenir une demande : le formulaire public, et
 * la reprise automatique des agréments du Conseil (App\Services\Ccc). Tant que
 * l'enregistrement vivait dans le contrôleur, la commande n'avait que deux
 * options — le recopier, ou simuler une requête HTTP. Les deux sont mauvaises :
 *
 *   - recopier, c'est se condamner à ce que les deux copies divergent. Le jour
 *     où l'on ajoute un appel après le save(), on l'ajoute à un seul endroit, et
 *     l'autre chemin devient silencieusement incomplet ;
 *   - simuler une requête HTTP, c'est faire dépendre une commande planifiée
 *     d'une session, d'un jeton CSRF et d'un serveur web. C'est fragile, et ça
 *     ne se teste pas.
 *
 * Maintenant les deux chemins remplissent le même DemandeCooperative et appellent
 * cette méthode. Il n'existe donc littéralement qu'un seul chemin d'écriture.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI EST RESTÉ DANS LE CONTRÔLEUR, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 * Tout ce qui relève du WEB, et rien d'autre : le brouillon Redis, la session,
 * le rangement des fichiers téléversés, et la forme des réponses JSON. Ce
 * service n'a aucune idée de ce qu'est une requête HTTP — c'est précisément ce
 * qui permet à la commande planifiée de l'appeler.
 */
class CooperativeSignupService
{
    /**
     * Enregistre une demande et déclenche ses effets de bord.
     *
     * @param DemandeCooperative $demande        Colonnes à écrire, fichiers DÉJÀ rangés sur le disque.
     * @param bool               $notifier       Envoyer l'email « un dossier est à examiner » ?
     * @param bool               $pousserVersPush Appeler « initCoopCreation » chez Panelys ?
     *
     * @throws DemandeCooperativeExistanteException si le matricule est déjà pris.
     * @throws RuntimeException                     si l'écriture en base échoue.
     */
    public function enregistrerDemande(
        DemandeCooperative $demande,
        bool $notifier = true,
        bool $pousserVersPush = true
    ): AgribusinessSign {
        $matricule = $demande->matricule();

        // On revérifie ICI, au moment de l'écriture, et ce n'est pas une redite du
        // contrôle fait par l'appelant. Entre le moment où l'appelant a vérifié et
        // celui où il écrit, il a pu s'écouler plusieurs minutes — et quelqu'un
        // d'autre a très bien pu inscrire la même coopérative entre-temps.
        //
        // Règle d'or : seul un contrôle fait au moment de l'écriture protège
        // vraiment. C'est d'autant plus vrai depuis qu'il existe DEUX écrivains
        // (le formulaire et la commande planifiée), qui peuvent tomber sur la même
        // coopérative en même temps.
        if ($this->existeDeja($matricule)) {
            throw new DemandeCooperativeExistanteException($matricule);
        }

        $agribusiness_sign = new AgribusinessSign;

        foreach ($demande->toArray() as $colonne => $valeur) {
            $agribusiness_sign->{$colonne} = $valeur;
        }

        if (! $agribusiness_sign->save()) {
            throw new RuntimeException("L'enregistrement de la demande {$matricule} a échoué.");
        }

        if ($pousserVersPush) {
            $this->pousserVersPanelys($agribusiness_sign);
        }

        if ($notifier) {
            $this->notifierEquipe($agribusiness_sign);
        }

        return $agribusiness_sign;
    }

    /**
     * Déclenche les effets de bord d'une demande déjà écrite.
     *
     * Séparée d'enregistrerDemande() pour un motif précis : ce sont deux appels
     * RÉSEAU (Panelys, puis le serveur de mail), et l'appelant automatique les
     * fait délibérément HORS de sa transaction. Les tenir à l'intérieur
     * maintiendrait un verrou d'écriture sur `agribusiness_signs` le temps que
     * Panelys réponde — ou n'en finisse pas de ne pas répondre.
     */
    public function pousserEtNotifier(AgribusinessSign $agribusiness_sign, bool $notifier = true): void
    {
        $this->pousserVersPanelys($agribusiness_sign);

        if ($notifier) {
            $this->notifierEquipe($agribusiness_sign);
        }
    }

    /** Ce matricule a-t-il déjà une demande en cours, ou une coopérative créée ? */
    public function existeDeja(string $matricule): bool
    {
        return AgribusinessSign::where('matricule', $matricule)->exists()
            || Agribusiness::where('reference', $matricule)->exists();
    }

    /**
     * Transmet la demande au système partenaire (Panelys).
     *
     * ⚠️ L'échec n'interrompt PAS le processus, et c'est volontaire : la demande
     * est déjà écrite, elle ne doit pas être perdue parce que Panelys est
     * momentanément injoignable. Le back-office dispose de l'action Nova
     * « ReplayCreationCooperative » exactement pour rejouer cet appel.
     *
     * Sans ce try/catch, une coupure réseau chez Panelys ferait remonter une
     * exception jusqu'à l'utilisateur APRÈS que sa demande a été enregistrée : il
     * verrait une erreur, recommencerait, et se heurterait alors au contrôle
     * d'unicité. Le pire des deux mondes.
     */
    private function pousserVersPanelys(AgribusinessSign $agribusiness_sign): void
    {
        try {
            $user = new User;
            AgribusinessSign::post($user->token(), $agribusiness_sign);
        } catch (\Throwable $e) {
            Log::error('Demande coopérative : appel initCoopCreation en échec', [
                'matricule' => $agribusiness_sign->matricule,
                'erreur' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Prévient l'équipe qu'une demande est à examiner.
     *
     * Les destinataires viennent de config/setbc.php : ils peuvent changer sans
     * qu'on modifie une ligne de code.
     *
     * Même raisonnement que ci-dessus pour le try/catch : un serveur de mail
     * indisponible ne doit pas faire perdre une demande déjà enregistrée.
     */
    private function notifierEquipe(AgribusinessSign $agribusiness_sign): void
    {
        try {
            Mail::send('backend.user.createCooperative', ['data' => $agribusiness_sign->toArray()], function ($message) {
                $message->to(config('setbc.notifications.cooperative_signup'))
                    ->subject('Demande Création de compte admin coopérative');
            });
        } catch (\Throwable $e) {
            Log::error('Demande coopérative : email de notification en échec', [
                'matricule' => $agribusiness_sign->matricule,
                'erreur' => $e->getMessage(),
            ]);
        }
    }
}
