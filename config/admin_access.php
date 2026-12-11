<?php

/*
|--------------------------------------------------------------------------
| Filtrage IP des interfaces d'administration (pentest V8, V11)
|--------------------------------------------------------------------------
|
| Nova (/admin, /nova-api, /nova-vendor), Horizon et Telescope ne répondent
| qu'aux adresses listées dans ADMIN_ALLOWED_IPS. Les autres reçoivent une
| 404, comme une route inexistante. Voir App\Http\Middleware\RestrictAdminByIp.
|
| ADMIN_ALLOWED_IPS : adresses ou plages CIDR, IPv4 ou IPv6, séparées par des
| virgules. Exemple : « 41.202.10.4,196.47.128.0/24,10.8.0.0/16 » (adresse
| fixe du bureau, plage du VPN…).
|
| ⚠️ Vide : le filtrage est INACTIF (comportement d'avant). À renseigner avant
| la production.
|
| ⚠️ Derrière un proxy ou un load balancer, l'adresse lue est celle du proxy
| tant qu'il n'est pas déclaré dans TrustProxies (réserve A1 du rapport) :
| toutes les requêtes seraient alors acceptées ou refusées ensemble.
|
*/

return [

    'allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('ADMIN_ALLOWED_IPS', ''))))),

    // Préfixes protégés, en plus des chemins de Nova, Horizon et Telescope lus
    // dans leur propre configuration.
    'extra_paths' => ['nova-api', 'nova-vendor'],

];
