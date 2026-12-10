<?php

namespace App\Http\Middleware;

use Illuminate\Http\Middleware\TrustHosts as Middleware;

/**
 * Pentest Panelys 09/12/2026, V4 : le serveur acceptait n'importe quel en-tête
 * Host et s'en servait pour ses URL absolues (redirections, lien de
 * réinitialisation Nova). Une demande de réinitialisation avec un Host piégé
 * pouvait envoyer à un administrateur un lien vers le domaine de l'attaquant.
 *
 * Seuls l'hôte d'APP_URL, ses sous-domaines et les hôtes listés dans
 * TRUSTED_HOSTS (séparés par des virgules, ex. « setbc.ci,www.setbc.ci ») sont
 * acceptés ; tout autre Host reçoit une 404. Laravel ne l'applique ni en local
 * ni dans les tests.
 *
 * ⚠️ Avant de déployer : APP_URL doit être l'adresse réellement servie, sinon
 * le site entier répond 404 — ajouter les autres noms dans TRUSTED_HOSTS.
 */
class TrustHosts extends Middleware
{
    /**
     * Get the host patterns that should be trusted.
     *
     * @return array
     */
    public function hosts()
    {
        $extra = array_filter(array_map('trim', explode(',', (string) config('app.trusted_hosts'))));

        return array_values(array_filter(array_merge(
            [$this->allSubdomainsOfApplicationUrl()],
            array_map(function ($host) {
                return '^' . preg_quote($host) . '$';
            }, $extra)
        )));
    }
}
