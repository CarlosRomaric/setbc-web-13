<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * ============================================================================
 *  LANCEUR DE TESTS — page /developer/tests
 * ============================================================================
 *
 * Permet de lancer la suite de tests depuis le navigateur, de voir le détail de
 * chaque test, et de suivre l'évolution du nombre de tests verts dans le temps.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ POURQUOI CETTE PAGE EST DANGEREUSE, ET COMMENT ON LA VERROUILLE
 * ----------------------------------------------------------------------------
 *
 * Une page web qui lance une commande sur le serveur, c'est une porte ouverte.
 * Si un attaquant parvenait à contrôler CE QUI est exécuté, il exécuterait ce
 * qu'il veut sur la machine. On pose donc TROIS verrous, et il faut les franchir
 * tous les trois :
 *
 *   1. RÔLE  — seul un utilisateur ayant le rôle « developer » entre ici
 *              (Gate « viewDeveloper », défini dans AuthServiceProvider).
 *
 *   2. ENVIRONNEMENT — interdit en production. Ce n'est pas de la prudence
 *              excessive : la suite de tests écrit dans la base « setbc_testing ».
 *              Une erreur de configuration en production, et on écrirait dans les
 *              vraies données. On refuse, point.
 *
 *   3. LISTE BLANCHE — et c'est le verrou le plus important. On ne prend JAMAIS
 *              le filtre PHPUnit envoyé par le navigateur. Le navigateur envoie
 *              une CLÉ (« login »), et on va chercher nous-mêmes le filtre
 *              correspondant dans config/dev-tests.php. Si la clé est inconnue,
 *              on s'arrête. Ainsi, même quelqu'un qui trafiquerait la requête ne
 *              peut faire exécuter que ce qui figure déjà dans le catalogue.
 *
 * On utilise en plus la classe Process de Symfony en lui passant un TABLEAU
 * d'arguments (et non une chaîne de commande). Du coup, même si une valeur
 * bizarre passait, elle serait traitée comme un simple argument et jamais
 * interprétée par le shell. C'est la protection contre « l'injection de
 * commande ».
 */
class TestRunnerController extends Controller
{
    /** Où l'on garde l'historique des exécutions, pour tracer la courbe d'évolution. */
    private const HISTORY_FILE = 'app/dev-tests-history.json';

    /** On ne conserve que les N derniers passages : inutile de garder tout depuis toujours. */
    private const HISTORY_MAX = 50;

    public function __construct()
    {
        $this->middleware('auth');
    }

    /** Verrous 1 et 2, appliqués à chaque point d'entrée de cette page. */
    private function guard(): void
    {
        $this->authorize('viewDeveloper');

        abort_if(
            app()->environment('production'),
            403,
            'Le lanceur de tests est désactivé en production : la suite écrit dans la base de test.'
        );
    }

    /** Affiche la page : le catalogue des tests + l'historique des exécutions. */
    public function index()
    {
        $this->guard();

        return view('developer.test-runner', [
            'groups' => config('dev-tests.groups'),
            'history' => $this->history(),
        ]);
    }

    /**
     * Lance un test (ou toute la suite) et renvoie le résultat en JSON.
     *
     * Appelée en AJAX par la page : c'est ce qui permet d'afficher les résultats
     * au fil de l'eau, sans recharger.
     */
    public function run(Request $request)
    {
        $this->guard();

        $key = $request->input('key');

        // --- VERROU 3 : LISTE BLANCHE ---------------------------------------
        // « all » est le seul mot-clé spécial autorisé. Tout le reste doit être
        // une clé qui existe VRAIMENT dans le catalogue.
        $test = null;

        if ($key !== 'all') {
            $test = $this->findTest($key);

            // Clé inconnue => on refuse. On ne « devine » pas, on ne « corrige »
            // pas : on s'arrête. C'est ça, une liste blanche.
            abort_if($test === null, 404, 'Test inconnu.');
        }

        $result = $this->runPhpUnit($test);

        // On n'enregistre dans l'historique que les exécutions COMPLÈTES : une
        // courbe qui mélangerait « 14 tests » et « 126 tests » ne voudrait rien dire.
        if ($key === 'all') {
            $this->remember($result);
        }

        return response()->json($result);
    }

    /** Retrouve un test dans le catalogue à partir de sa clé. */
    private function findTest(?string $key): ?array
    {
        if (empty($key)) {
            return null;
        }

        foreach (config('dev-tests.groups') as $group) {
            if (isset($group['tests'][$key])) {
                return $group['tests'][$key];
            }
        }

        return null;
    }

    /**
     * Exécute réellement « php artisan test » et analyse la sortie.
     *
     * @param array|null $test Entrée du catalogue, ou null pour lancer TOUTE la suite.
     */
    private function runPhpUnit(?array $test): array
    {
        // Le tableau d'arguments, et non une chaîne : voir l'explication en tête
        // de classe (protection contre l'injection de commande).
        $command = [$this->phpBinary(), 'artisan', 'test'];

        // Deux façons de cibler, selon ce que dit le catalogue :
        //   - « path »   : un dossier entier (ex. tests/Feature/Stats) ;
        //   - « filter » : une expression régulière sur les noms de classes.
        //
        // Le « path » est indispensable pour un dossier : --filter ne s'applique
        // qu'aux noms de classes et ne sait pas viser un répertoire.
        if ($test !== null) {
            if (! empty($test['path'])) {
                $command[] = $test['path'];
            } else {
                $command[] = '--filter';
                $command[] = $test['filter'];
            }
        }

        $process = new Process($command, base_path());

        // Sans limite de temps, une suite qui part en boucle bloquerait le serveur
        // web indéfiniment. 5 minutes, c'est large : la suite complète tourne en
        // une quinzaine de secondes.
        $process->setTimeout(300);

        $startedAt = microtime(true);
        $process->run();
        $duration = round(microtime(true) - $startedAt, 1);

        // On concatène la sortie standard et la sortie d'erreur : PHPUnit écrit
        // sur les deux, et on veut tout montrer au développeur.
        $output = $process->getOutput() . $process->getErrorOutput();

        // La sortie contient des codes couleur ANSI (illisibles dans un navigateur) :
        // on les retire.
        $clean = preg_replace('/\e\[[0-9;]*m/', '', $output);

        $counts = $this->parseCounts($clean);

        // Nombre total de tests réellement exécutés.
        $total = $counts['passed'] + $counts['failed'];

        // ⚠️ DEUX CONDITIONS pour parler de succès, et il faut les DEUX :
        //
        //   1. le code de sortie vaut 0 ;
        //   2. au moins un test s'est réellement exécuté.
        //
        // Pourquoi la seconde ? Parce qu'on s'est fait avoir exactement là-dessus.
        // La page lançait par erreur « php-cgi.exe » au lieu de « php.exe » : le
        // processus sortait avec le code 0, sans avoir exécuté le moindre test. La
        // page affichait alors « 0 vert, 0 échec » avec une pastille VERTE — le
        // pire résultat possible, car il rassure à tort.
        //
        // Retenez le principe : « zéro test exécuté » n'est JAMAIS un succès. Un
        // filet de sécurité qui ne s'exécute pas ne protège rien, et doit le dire.
        $success = $process->getExitCode() === 0 && $total > 0;

        // Si rien ne s'est exécuté, on l'explique en toutes lettres dans la console :
        // une sortie vide laisserait le développeur sans la moindre piste.
        if ($total === 0) {
            $clean = "⚠️ AUCUN TEST N'A ÉTÉ EXÉCUTÉ.\n"
                . "Commande lancée : " . implode(' ', $command) . "\n"
                . "Code de sortie  : " . $process->getExitCode() . "\n"
                . "Cause la plus fréquente : l'exécutable PHP utilisé n'est pas celui\n"
                . "de la ligne de commande (php-cgi.exe / php-fpm ne savent pas lancer\n"
                . "un script). Renseignez DEV_TESTS_PHP_BINARY dans le fichier .env avec\n"
                . "le chemin complet de php.exe.\n\n"
                . "--- Sortie brute du processus ---\n" . $clean;
        }

        return [
            'success' => $success,
            'exit_code' => $process->getExitCode(),
            'passed' => $counts['passed'],
            'failed' => $counts['failed'],
            'duration' => $duration,
            'output' => $clean,
            'ran_at' => now()->format('d/m/Y H:i:s'),
        ];
    }

    /**
     * Extrait « X passed, Y failed » de la sortie de PHPUnit.
     *
     * Exemple de ligne visée : « Tests:  126 passed »
     */
    private function parseCounts(string $output): array
    {
        preg_match('/(\d+)\s+passed/', $output, $passed);
        preg_match('/(\d+)\s+failed/', $output, $failed);

        return [
            'passed' => isset($passed[1]) ? (int) $passed[1] : 0,
            'failed' => isset($failed[1]) ? (int) $failed[1] : 0,
        ];
    }

    /**
     * ------------------------------------------------------------------------
     *  TROUVER LE VRAI PHP « LIGNE DE COMMANDE »
     * ------------------------------------------------------------------------
     *
     * C'est le piège qui nous a coûté cette panne, et il mérite d'être compris.
     *
     * PHP est livré en PLUSIEURS exécutables, qui ne font pas le même métier :
     *
     *      php.exe      -> la version « CLI », celle qui lance des scripts.
     *                      C'est la SEULE qui sait exécuter « artisan test ».
     *      php-cgi.exe  -> la version servie par le serveur web (FastCGI).
     *      php-fpm      -> l'équivalent sous Linux / macOS.
     *      php-win.exe  -> la version sans fenêtre de console.
     *
     * La constante PHP_BINARY donne l'exécutable ACTUELLEMENT EN TRAIN DE TOURNER.
     * Or ce code tourne dans une page web : PHP_BINARY vaut donc « php-cgi.exe »,
     * et surtout PAS « php.exe ».
     *
     * Et voici le piège : lancer « php-cgi.exe artisan test » ne provoque aucune
     * erreur visible. Le processus démarre, ne comprend pas qu'on lui demande de
     * jouer un script, et ressort tranquillement avec le code 0. Zéro test
     * exécuté, zéro message d'erreur — juste une page qui affiche fièrement
     * « 0 vert, 0 échec ».
     *
     * Leçon : toujours valider une fonctionnalité DANS l'environnement où elle
     * tourne. Testée en ligne de commande, cette page marchait parfaitement, parce
     * qu'en ligne de commande PHP_BINARY vaut déjà php.exe. Le bug ne pouvait
     * apparaître que dans le navigateur.
     */
    private function phpBinary(): string
    {
        // 1) Un chemin explicite dans le .env l'emporte toujours. C'est la porte de
        //    sortie quand la détection automatique échoue sur une machine donnée.
        $configured = config('dev-tests.php_binary');

        if (! empty($configured)) {
            return $configured;
        }

        $binary = PHP_BINARY;
        $name = strtolower(basename($binary));

        // 2) Sommes-nous déjà sur le bon exécutable ? Si son nom n'est PAS l'une des
        //    variantes « serveur », on le garde tel quel (cas de la ligne de commande).
        $variantesServeur = ['php-cgi', 'php-fpm', 'php-win'];

        $estVarianteServeur = false;
        foreach ($variantesServeur as $variante) {
            if (strpos($name, $variante) !== false) {
                $estVarianteServeur = true;
                break;
            }
        }

        if (! $estVarianteServeur) {
            return $binary;
        }

        // 3) On cherche php.exe (ou php) DANS LE MÊME DOSSIER. Les différentes
        //    variantes sont toujours livrées côte à côte.
        foreach (['php.exe', 'php'] as $candidat) {
            $chemin = dirname($binary) . DIRECTORY_SEPARATOR . $candidat;

            if (file_exists($chemin)) {
                return $chemin;
            }
        }

        // 4) Dernier recours : on espère que « php » est dans le PATH du système.
        //    Si ce n'est pas le cas, la vérification « zéro test exécuté » de
        //    runPhpUnit() attrapera l'échec et l'expliquera clairement.
        return 'php';
    }

    // ------------------------------------------------------------------------
    //  HISTORIQUE (pour la courbe d'évolution)
    // ------------------------------------------------------------------------

    /**
     * L'historique est un simple fichier JSON.
     *
     * Pourquoi pas une table en base ? Parce que ce sont des données jetables, qui
     * ne concernent QUE la machine du développeur. Créer une migration et une table
     * pour ça alourdirait la production sans aucun bénéfice. Un fichier suffit.
     */
    private function history(): array
    {
        $path = storage_path(self::HISTORY_FILE);

        if (! File::exists($path)) {
            return [];
        }

        $history = json_decode(File::get($path), true);

        return is_array($history) ? $history : [];
    }

    /** Ajoute une exécution complète à l'historique. */
    private function remember(array $result): void
    {
        $history = $this->history();

        $history[] = [
            'at' => $result['ran_at'],
            'passed' => $result['passed'],
            'failed' => $result['failed'],
            'duration' => $result['duration'],
            'success' => $result['success'],
        ];

        // On ne garde que les derniers passages, sinon le fichier grossit sans fin.
        // array_slice avec un indice négatif prend les N DERNIERS éléments.
        $history = array_slice($history, -self::HISTORY_MAX);

        File::put(storage_path(self::HISTORY_FILE), json_encode($history, JSON_PRETTY_PRINT));
    }
}
