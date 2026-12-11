<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Pentest Panelys 09/12/2026, V8 et V11 : Nova, Horizon et Telescope étaient
 * accessibles depuis tout Internet. Ils ne répondent plus qu'aux adresses de
 * config/admin_access.php (ADMIN_ALLOWED_IPS) ; les autres reçoivent une 404,
 * pour ne pas confirmer l'existence de l'interface.
 *
 * Middleware GLOBAL, placé après TrustProxies (pour lire la vraie adresse du
 * client derrière un proxy déclaré) et après SecurityHeaders (pour que la 404
 * porte aussi les en-têtes de sécurité), avant le routage : il couvre aussi la
 * page de connexion Nova et la réinitialisation de mot de passe.
 *
 * Le chemin comparé est DÉCODÉ (« /admi%6E » arrive sur /admin) et mis en
 * minuscules : il ne doit pas exister d'écriture de l'URL qui atteigne
 * l'interface sans passer par ce contrôle.
 *
 * Entrées de la liste (revue appsec du 11/12/2026) : chaque entrée est validée
 * (adresse IPv4 ou IPv6, masque de 1 à 32 ou de 1 à 128). Une entrée invalide
 * ou trop large (« /0 ») est ignorée et signalée dans le journal. Si la liste
 * est renseignée mais qu'AUCUNE entrée n'est valide, tout le monde est refusé :
 * une faute de frappe ne doit pas ouvrir l'accès.
 *
 * Liste vide : filtrage inactif.
 */
class RestrictAdminByIp
{
    /** Entrées déjà signalées, pour n'écrire qu'une fois par processus. */
    private static array $reported = [];

    public function handle(Request $request, Closure $next)
    {
        $configured = (array) config('admin_access.allowed_ips', []);

        if ($configured === [] || ! $this->isAdminPath($request)) {
            return $next($request);
        }

        $allowed = $this->validEntries($configured);

        if ($allowed === [] || ! IpUtils::checkIp((string) $request->ip(), $allowed)) {
            abort(404);
        }

        return $next($request);
    }

    /**
     * @param  array<int, mixed>  $entries
     * @return array<int, string>
     */
    private function validEntries(array $entries): array
    {
        $valid = [];

        foreach ($entries as $entry) {
            $entry = trim((string) $entry);

            if (self::isValidEntry($entry)) {
                $valid[] = $entry;
            } else {
                $this->report($entry);
            }
        }

        if ($valid === []) {
            $this->report('*aucune*', 'critical');
        }

        return $valid;
    }

    public static function isValidEntry(string $entry): bool
    {
        $parts = explode('/', $entry, 2);
        $address = $parts[0];

        if (filter_var($address, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        if (! isset($parts[1])) {
            return true;
        }

        $max = filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 128 : 32;

        return ctype_digit($parts[1]) && (int) $parts[1] >= 1 && (int) $parts[1] <= $max;
    }

    private function report(string $entry, string $level = 'warning'): void
    {
        if (isset(self::$reported[$entry])) {
            return;
        }
        self::$reported[$entry] = true;

        if ($level === 'critical') {
            Log::critical('ADMIN_ALLOWED_IPS ne contient aucune entrée valide : accès à l\'administration refusé à tous.');
        } else {
            Log::warning('ADMIN_ALLOWED_IPS : entrée invalide ou trop large ignorée.', ['entree' => $entry]);
        }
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
