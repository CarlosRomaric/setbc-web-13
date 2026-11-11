<?php

namespace App\Http\Middleware;

use App\Services\Dashboard\DashboardKpiCache;
use Closure;
use Illuminate\Http\Request;

/**
 * Sert une carte du tableau de bord depuis le cache rempli par
 * dashboard:warm-kpis. Voir App\Services\Dashboard\DashboardKpiCache.
 *
 * - Valeur en cache : réponse immédiate, avec l'heure de son calcul.
 * - Absente, ou « ?fresh=1 » (bouton « Actualiser ») : calcul à la demande,
 *   comme avant, puis rangée pour les suivants.
 * - Profil coopérative, coopérative choisie, autre paramètre : non concerné.
 */
class ServeDashboardKpiFromCache
{
    private DashboardKpiCache $cache;

    public function __construct(DashboardKpiCache $cache)
    {
        $this->cache = $cache;
    }

    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $this->cache->enabled() || ! $request->isMethod('GET') || is_null($user) || ! $request->hasSession()) {
            return $next($request);
        }

        $chemin = '/' . ltrim($request->path(), '/');

        // Un paramètre autre que « fresh » (agribusiness_id…) change le
        // calcul : on ne s'en mêle pas.
        if (! $this->cache->estUneCarte($chemin) || array_diff(array_keys($request->query()), ['fresh'])) {
            return $next($request);
        }

        $vue = $this->cache->vueDe($user, $request->session());
        if (is_null($vue)) {
            return $next($request);
        }

        $this->cache->inscrire($vue, (string) $user->getKey());

        if (! $request->boolean('fresh') && $entree = $this->cache->lire($vue, $chemin)) {
            return $this->cache->enReponse($entree);
        }

        $reponse = $next($request);

        if ($calculeA = $this->cache->ranger($vue, $chemin, $reponse)) {
            $reponse->headers->set(DashboardKpiCache::HEADER, $calculeA);
        }

        return $reponse;
    }
}
