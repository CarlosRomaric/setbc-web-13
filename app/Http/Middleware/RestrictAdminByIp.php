<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Pentest Panelys 09/12/2026, V8 et V11 : Nova, Horizon et Telescope étaient
 * accessibles depuis tout Internet. Ils ne répondent plus qu'aux adresses de
 * config/admin_access.php (ADMIN_ALLOWED_IPS) ; les autres reçoivent une 404,
 * pour ne pas confirmer l'existence de l'interface.
 *
 * Middleware GLOBAL, placé après TrustProxies (pour lire la vraie adresse du
 * client derrière un proxy déclaré) et avant le routage : il couvre aussi la
 * page de connexion Nova et la réinitialisation de mot de passe.
 *
 * Le chemin comparé est DÉCODÉ (« /admi%6E » arrive sur /admin) et mis en
 * minuscules : il ne doit pas exister d'écriture de l'URL qui atteigne
 * l'interface sans passer par ce contrôle.
 *
 * Liste vide : filtrage inactif.
 */
class RestrictAdminByIp
{
    public function handle(Request $request, Closure $next)
    {
        $allowed = (array) config('admin_access.allowed_ips', []);

        if ($allowed === [] || ! $this->isAdminPath($request)) {
            return $next($request);
        }

        if (! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(404);
        }

        return $next($request);
    }

    private function isAdminPath(Request $request): bool
    {
        $path = strtolower(trim(rawurldecode($request->path()), '/'));

        foreach ($this->prefixes() as $prefix) {
            if ($path === $prefix || strncmp($path, $prefix . '/', strlen($prefix) + 1) === 0) {
                return true;
            }
        }

        return false;
    }

    private function prefixes(): array
    {
        $prefixes = array_merge(
            [config('nova.path'), config('horizon.path'), config('telescope.path')],
            (array) config('admin_access.extra_paths', [])
        );

        return array_values(array_filter(array_map(function ($p) {
            return strtolower(trim((string) $p, '/'));
        }, $prefixes)));
    }
}
