<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Dashboard\DashboardKpiCache;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

/**
 * Recalcule les cartes du tableau de bord des vues consultées (profil national
 * ou DELEGATION × produit choisi), toutes les 10 minutes.
 *
 * ⚠️ UNE CARTE À LA FOIS, UNE VUE À LA FOIS. C'est voulu : à l'ouverture de
 * l'écran, 26 requêtes lourdes partent en même temps sur la base ; ici c'est
 * une seule à tout instant. Le 02/11/2026, kpi:warm-statistics planifié CHAQUE
 * MINUTE avait provoqué des vagues de lenteur ; d'où l'intervalle de 10
 * minutes, withoutOverlapping, et l'arrêt au bout de max_minutes.
 *
 * Le calcul passe par la route et le contrôleur eux-mêmes (sans middleware),
 * avec l'utilisateur et la session de la vue : la valeur rangée est celle que
 * l'écran aurait calculée.
 */
class WarmDashboardKpis extends Command
{
    protected $signature = 'dashboard:warm-kpis
        {--max-minutes= : Arrêt au-delà de ce temps (défaut : config dashboard_kpi.max_minutes)}
        {--dry-run : Liste les vues sans rien calculer}';

    protected $description = 'Calcule d\'avance les cartes du tableau de bord (profils nationaux et délégations)';

    public function handle(DashboardKpiCache $cache, Router $router): int
    {
        if (! $cache->enabled()) {
            $this->info('Cache des cartes désactivé (DASHBOARD_KPI_CACHE=false).');

            return self::SUCCESS;
        }

        $vues = $cache->vuesARechauffer();
        $this->info(count($vues) . ' vue(s) à réchauffer.');

        if ($this->option('dry-run')) {
            foreach ($vues as $cle => $v) {
                $this->line(sprintf('%s  user %s  %s', substr($cle, 0, 10), $v['user_id'], json_encode($v['vue'])));
            }

            return self::SUCCESS;
        }

        $maxSecondes = 60 * (int) ($this->option('max-minutes') ?? config('dashboard_kpi.max_minutes', 9));
        $debut = microtime(true);

        // La session des contrôleurs (helper session()) : un magasin en
        // mémoire, rempli pour chaque vue. Rien n'est écrit nulle part.
        config(['session.driver' => 'array']);
        $session = app('session')->driver();

        $calculees = 0;
        $echecs = 0;
        $interrompu = false;

        foreach ($vues as $cle => $v) {
            $user = User::find($v['user_id']);

            // L'utilisateur a disparu ou changé de profil : la vue sera
            // réinscrite par le prochain qui l'ouvre.
            if (is_null($user) || $cache->profilDe($user) !== $v['vue']['profil']) {
                $cache->oublierVue($cle);
                continue;
            }

            $session->flush();
            foreach ($v['vue']['session'] as $nom => $valeur) {
                $session->put($nom, $valeur);
            }
            Auth::guard()->setUser($user);

            foreach ($cache->chemins() as $chemin) {
                if (microtime(true) - $debut > $maxSecondes) {
                    $interrompu = true;
                    break 2;
                }

                $t = microtime(true);

                try {
                    $reponse = $this->calculer($router, $chemin, $session, $user);
                    $cache->ranger($v['vue'], $chemin, $reponse);
                    $calculees++;
                } catch (\Throwable $e) {
                    $echecs++;
                    Log::warning('dashboard:warm-kpis : carte en échec', [
                        'chemin' => $chemin,
                        'user_id' => $user->id,
                        'message' => $e->getMessage(),
                    ]);
                }

                if ($this->output->isVerbose()) {
                    $this->line(sprintf('  %-48s %6d ms', $chemin, (microtime(true) - $t) * 1000));
                }
            }
        }

        $resume = [
            'vues' => count($vues),
            'cartes' => $calculees,
            'echecs' => $echecs,
            'secondes' => round(microtime(true) - $debut, 1),
            'interrompu' => $interrompu,
        ];
        Log::info('dashboard:warm-kpis', $resume);
        $this->info(json_encode($resume));

        return self::SUCCESS;
    }

    private function calculer(Router $router, string $chemin, $session, User $user)
    {
        $request = Request::create($chemin, 'GET');
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $user);

        $route = $router->getRoutes()->match($request);
        $request->setRouteResolver(fn () => $route);
        app()->instance('request', $request);

        // Le contrôleur est gardé sur l'objet route : son constructeur
        // (StatsController lit la campagne en session) doit être rejoué pour
        // chaque vue.
        $route->flushController();

        return Router::toResponse($request, $route->run());
    }
}
