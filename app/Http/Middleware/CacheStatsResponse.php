<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * ============================================================================
 *  CACHE COURT DES CARTES DU TABLEAU DE BORD — PAR UTILISATEUR
 * ============================================================================
 *
 * Le tableau de bord remplit chacune de ses cartes par une demande séparée
 * (public/js/stats.js) : environ 28 à chaque ouverture, chacune relançant ses
 * calculs en base. Revenir sur le tableau de bord, le rafraîchir ou l'ouvrir
 * dans un second onglet refaisait TOUS ces calculs, alors que les chiffres
 * n'avaient pas eu le temps de changer.
 *
 * Ce middleware garde la réponse de chaque carte pendant une courte durée
 * (60 secondes par défaut, voir config/cache.php « stats_ttl »). Pendant ce
 * temps, la même demande du même utilisateur reçoit la réponse gardée, sans
 * aucune requête en base.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LA CLÉ DOIT CONTENIR TOUT CE QUI CHANGE LE CHIFFRE
 * ----------------------------------------------------------------------------
 *
 * Une réponse gardée ne doit JAMAIS être servie à quelqu'un qui aurait dû
 * obtenir un autre chiffre. La clé réunit donc tout ce que lisent les calculs :
 *
 *   - l'UTILISATEUR (son id) : le périmètre dépend de son profil, de sa
 *     coopérative, de sa délégation. Un cache PAR UTILISATEUR ne peut pas
 *     faire fuir le chiffre d'une coopérative vers une autre ;
 *   - l'ADRESSE complète, paramètres compris (ex. /calculate-total-purchases
 *     ?agribusiness_id=…, /purchase-stats/{year}?compagne_id=…) ;
 *   - la SESSION : produit choisi (speculation_id), campagne choisie
 *     (year_id), coopérative consultée (agribusiness_id). Changer de produit
 *     dans le sélecteur donne donc une autre clé : les chiffres suivent.
 *
 * Si un futur calcul lit une AUTRE valeur de session, il faut l'ajouter à
 * cleDeCache(), sinon deux situations différentes partageraient la même
 * réponse pendant la durée du cache.
 *
 * ----------------------------------------------------------------------------
 *  CE QUI N'EST PAS GARDÉ
 * ----------------------------------------------------------------------------
 *
 *   - toute réponse autre que 200 (erreur, refus, redirection) : une panne
 *     passagère ne doit pas rester affichée une minute ;
 *   - toute demande autre que GET, ou sans utilisateur connecté ;
 *   - tout, si « stats_ttl » vaut 0 : c'est l'interrupteur pour couper le
 *     cache sans toucher au code (STATS_CACHE_TTL=0 dans le .env).
 *
 * L'en-tête « X-Stats-Cache » (HIT ou MISS) indique, dans l'onglet Réseau du
 * navigateur, si la réponse vient du cache. Utile pour diagnostiquer.
 */
class CacheStatsResponse
{
    public function handle(Request $request, Closure $next)
    {
        $duree = (int) config('cache.stats_ttl', 60);
        $user = $request->user();

        if ($duree <= 0 || ! $request->isMethod('GET') || is_null($user)) {
            return $next($request);
        }

        $cle = $this->cleDeCache($request, $user->getAuthIdentifier());

        $gardee = Cache::get($cle);

        if (is_array($gardee)) {
            return response($gardee['content'], 200, [
                'Content-Type' => $gardee['content_type'],
                'X-Stats-Cache' => 'HIT',
            ]);
        }

        $response = $next($request);

        if ($response instanceof Response && $response->getStatusCode() === 200) {
            // On garde le texte EXACT de la réponse : la carte relit le même JSON,
            // au caractère près, qu'il vienne du calcul ou du cache.
            Cache::put($cle, [
                'content' => $response->getContent(),
                'content_type' => $response->headers->get('Content-Type', 'application/json'),
            ], $duree);
        }

        if ($response instanceof Response) {
            $response->headers->set('X-Stats-Cache', 'MISS');
        }

        return $response;
    }

    /**
     * La clé : utilisateur + adresse complète + valeurs de session lues par les
     * calculs. Passée dans sha1 pour rester courte quel que soit le pilote de
     * cache (certains limitent la longueur des clés).
     */
    private function cleDeCache(Request $request, $userId): string
    {
        $parametres = $request->query();
        ksort($parametres);

        return 'stats:' . sha1(json_encode([
            'user' => (string) $userId,
            'path' => $request->path(),
            'query' => $parametres,
            'speculation_id' => session()->get('speculation_id'),
            'year_id' => session()->get('year_id'),
            'agribusiness_id' => session()->get('agribusiness_id'),
        ]));
    }
}
