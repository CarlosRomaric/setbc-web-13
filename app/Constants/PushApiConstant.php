<?php

namespace App\Constants;

class PushApiConstant
{
    // Appels Push faits pendant les requêtes web : un Push muet bloquait
    // chaque worker php-fpm jusqu'à 300 s × 2 essais et saturait le pool
    // (panne setbc.ci du 04/12/2026). On échoue vite à la place.
    const HTTP_RETRY_NUMBER = 1;
    const HTTP_CONNECTION_TIMEOUT = 5;
}
