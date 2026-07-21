<?php

return [

    'host' => env('PANELYS_PUSH_HOST', 'https://partnerapi.panelys.com'),
    'username' => env('PANELYS_PUSH_USERNAME', ''),
    'password' => env('PANELYS_PUSH_PASSWORD', ''),
    'timeout' => env('PANELYS_PUSH_TIMEOUT', 30),
    'connect_timeout' => env('PANELYS_PUSH_CONNECT_TIMEOUT', 10),

];
