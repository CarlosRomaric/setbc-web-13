<?php
return [
    'production' => [
        'm.bogui@panelys.com',
        'i.fleifel@panelys.com',
        'agbozia@panelys.com',
        'a.nadou@panelys.com',
        'e.botcheme@panelys.com',
        'm.koffi@panelys.com',
        'al.diabate@panelys.com',
        // Ajoutée en production par une modification locale du serveur, donc
        // absente du dépôt et à réappliquer à chaque déploiement. Remontée ici.
        'r.gnaba@push-ci.com',
    ],
    'local'=> [
        'i.fleifel@panelys.com',
        'c.nguetta@panelys.com'
    ],
    'alert-emails' => [
        'i.fleifel@panelys.com',
        'g.mian@panelys.com',
        'c.nguetta@panelys.com',
        'r.gnaba@push-ci.com',
        'a.nadou@push-ci.com'
    ]
];
