<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * ============================================================================
 *  LANCER LA RÉGULARISATION DES IDENTIFIANTS PANELYS DEPUIS LE NAVIGATEUR
 * ============================================================================
 *
 * La commande `users:regulariser-username-panelys` fait tout le
 * travail. Cet écran ne fait que l'appeler et montrer sa sortie : aucune règle
 * métier n'est dupliquée ici, sans quoi l'écran et la ligne de commande
 * finiraient par ne plus dire la même chose.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI UN APPEL SYNCHRONE, ET PAS LE MODÈLE DE `executeZip`
 * ----------------------------------------------------------------------------
 *
 * DeveloperController::executeZip lance un processus en arrière-plan, écrit son
 * PID dans un fichier et le navigateur interroge la sortie en boucle. C'est
 * indispensable pour un export qui dure des minutes ; ici la commande parcourt
 * quelques milliers de lignes et répond en quelques secondes.
 *
 * Surtout, ce modèle repose sur `ps -p` et sur `&` : il ne fonctionne que sous
 * Unix. L'appel synchrone par Artisan::call() se comporte à l'identique sur le
 * poste de développement Windows et sur le serveur, et supprime toute la
 * plomberie de fichiers temporaires.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI PROTÈGE L'ÉCRITURE
 * ----------------------------------------------------------------------------
 *
 * Artisan::call() n'est jamais interactif : la question posée par la commande
 * (`confirm()`) est donc PASSÉE. La confirmation humaine doit exister ici, sinon
 * elle n'existe nulle part — c'est la phrase à recopier dans le formulaire.
 *
 * Et puisque l'instantané est le seul moyen d'annuler ligne à ligne, cet écran
 * ne laisse jamais l'écriture partir sans lui : il le pose lui-même, crée son
 * dossier au besoin, et offre le fichier en téléchargement une fois la commande
 * terminée.
 */
class UsernamePanelysRegularisationController extends Controller
{
    /**
     * La phrase que l'utilisateur recopie pour écrire réellement. Un mot qu'on
     * ne tape pas par réflexe, contrairement à « oui » ou à une case à cocher
     * qu'un double-clic suffit à activer.
     */
    private const PHRASE_DE_CONFIRMATION = 'REGULARISER';

    /**
     * Le dossier des instantanés, sous storage/app : hors du dossier public,
     * puisque ces fichiers portent des numéros de téléphone.
     */
    private const DOSSIER_INSTANTANES = 'regularisation-push';

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index()
    {
        $this->authorize('viewDeveloper');

        return view('developer.username-panelys-regularisation', [
            'phraseDeConfirmation' => self::PHRASE_DE_CONFIRMATION,
            'instantanes' => $this->instantanesExistants(),
        ]);
    }

    /**
     * Exécute la commande et renvoie sa sortie telle quelle.
     *
     * La sortie n'est pas réinterprétée : ce que l'écran affiche est exactement
     * ce qu'un développeur verrait dans son terminal, y compris les tableaux et
     * les avertissements. Reformater ici, c'est risquer de masquer une ligne que
     * la commande jugeait importante.
     */
    public function run(Request $request)
    {
        $this->authorize('viewDeveloper');

        $donnees = $request->validate([
            // Le profil décide de la RÈGLE DE CALCUL, pas seulement du filtre :
            // coopérative = numéro de la structure, délégué = numéro personnel,
            // ADG et magasinier = AUCUNE valeur, faute de compte de monnaie
            // électronique. Une valeur inattendue ne doit jamais atteindre la
            // commande.
            'profil' => 'required|in:cooperative,delegue,adg,magasinier',
            'reference' => 'nullable|string|max:50',
            'valeur' => 'nullable|string|max:20',
            'seulement_doublons' => 'nullable|boolean',
            'limite' => 'nullable|integer|min:0|max:5000',
            'appliquer' => 'nullable|boolean',
            'confirmation' => 'nullable|string',
        ]);

        $appliquer = (bool) ($donnees['appliquer'] ?? false);

        if ($appliquer && trim((string) ($donnees['confirmation'] ?? '')) !== self::PHRASE_DE_CONFIRMATION) {
            return response()->json([
                'success' => false,
                'message' => 'Écriture refusée : la phrase de confirmation ne correspond pas.',
            ], 422);
        }

        $options = ['--profil' => $donnees['profil']];

        if (! empty($donnees['reference'])) {
            $options['--reference'] = trim($donnees['reference']);
        }

        if (! empty($donnees['valeur'])) {
            $options['--valeur'] = trim($donnees['valeur']);
        }

        if (! empty($donnees['seulement_doublons'])) {
            $options['--seulement-doublons'] = true;
        }

        if (! empty($donnees['limite'])) {
            $options['--limite'] = (int) $donnees['limite'];
        }

        $instantane = null;

        if ($appliquer) {
            $options['--appliquer'] = true;

            // Contre-intuitif mais vérifié par le test : l'entrée fabriquée par
            // Artisan::call() se déclare INTERACTIVE. La commande pose donc sa
            // question, personne n'y répond, confirm() rend sa valeur par défaut
            // — false — et l'écriture est annulée en silence. L'écran afficherait
            // « Annulé » sans que l'utilisateur comprenne ce qu'il a mal fait.
            //
            // La confirmation humaine existe déjà ici, c'est la phrase recopiée
            // plus haut ; celle de la console est donc explicitement écartée.
            $options['--no-interaction'] = true;

            // L'instantané est imposé, pas proposé : la commande s'arrête d'elle-même
            // s'il n'est pas inscriptible, ce qui vaut mieux qu'une écriture sans
            // retour arrière possible.
            $instantane = $this->preparerInstantane();
            $options['--instantane'] = $instantane['chemin_absolu'];
        }

        // Une commande lancée depuis le navigateur hérite du temps limite de PHP-FPM.
        // Quelques milliers de lignes tiennent largement dans cette marge.
        @set_time_limit(300);

        try {
            $code = Artisan::call('users:regulariser-username-panelys', $options);
            $sortie = Artisan::output();
        } catch (\Throwable $e) {
            Log::error('developer.username-panelys.run: echec', [
                'user_id' => auth()->id(),
                'options' => $options,
                'exception' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => "La commande a échoué : " . $e->getMessage(),
            ], 500);
        }

        // Une écriture lancée depuis une interface web doit laisser une trace
        // nominative : la sortie console, elle, disparaît avec l'onglet.
        if ($appliquer) {
            Log::warning('developer.username-panelys.run: ECRITURE', [
                'user_id' => auth()->id(),
                'email' => optional(auth()->user())->email,
                'options' => array_diff_key($options, ['--instantane' => null]),
                'instantane' => $instantane['nom'] ?? null,
                'code_sortie' => $code,
            ]);
        }

        return response()->json([
            'success' => true,
            'applique' => $appliquer,
            'profil' => $donnees['profil'],
            'code_sortie' => $code,
            'sortie' => $sortie,
            'instantane' => ($instantane && file_exists($instantane['chemin_absolu']))
                ? ['nom' => $instantane['nom'], 'url' => route('developer.username-panelys.instantane', $instantane['nom'])]
                : null,
        ]);
    }

    /**
     * Sert un instantané au téléchargement.
     *
     * Le nom est réduit à son seul basename et le fichier doit exister dans le
     * dossier des instantanés : un nom venu de l'URL ne désigne jamais un chemin.
     */
    public function instantane(string $nom)
    {
        $this->authorize('viewDeveloper');

        $nom = basename($nom);
        $chemin = storage_path('app/' . self::DOSSIER_INSTANTANES . '/' . $nom);

        abort_unless(Str::endsWith($nom, '.csv') && is_file($chemin), 404);

        return response()->download($chemin);
    }

    /**
     * Crée le dossier des instantanés et calcule le nom du fichier.
     *
     * Le nom porte l'horodatage et l'identifiant de l'utilisateur : deux
     * exécutions ne s'écrasent jamais, et on sait qui a lancé laquelle sans
     * ouvrir le fichier.
     */
    private function preparerInstantane(): array
    {
        $dossier = storage_path('app/' . self::DOSSIER_INSTANTANES);

        if (! is_dir($dossier)) {
            @mkdir($dossier, 0775, true);
        }

        $nom = 'push-avant-' . now()->format('Ymd-His') . '-u' . (auth()->id() ?: 'anonyme') . '.csv';

        return [
            'nom' => $nom,
            'chemin_absolu' => $dossier . DIRECTORY_SEPARATOR . $nom,
        ];
    }

    /**
     * Les instantanés déjà produits, du plus récent au plus ancien.
     *
     * Ils sont listés pour que le retour arrière reste à portée de main : après
     * une écriture malheureuse, chercher le fichier sur le serveur est le moment
     * où l'on perd du temps.
     */
    private function instantanesExistants(): array
    {
        $dossier = storage_path('app/' . self::DOSSIER_INSTANTANES);

        if (! is_dir($dossier)) {
            return [];
        }

        $fichiers = glob($dossier . DIRECTORY_SEPARATOR . '*.csv') ?: [];

        usort($fichiers, function ($a, $b) {
            return filemtime($b) <=> filemtime($a);
        });

        return array_map(function ($chemin) {
            return [
                'nom' => basename($chemin),
                'taille' => filesize($chemin),
                'date' => date('d/m/Y H:i', filemtime($chemin)),
                'url' => route('developer.username-panelys.instantane', basename($chemin)),
            ];
        }, array_slice($fichiers, 0, 10));
    }
}
