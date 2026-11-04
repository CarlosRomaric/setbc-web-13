<?php

namespace App\Services\Mcp\Sql;

use RuntimeException;

/**
 * Le service ne peut pas exécuter la requête : compte non configuré, serveur de production, compte trop privilégié, trop de requêtes en cours.
 */
class SqlUnavailable extends RuntimeException
{
}
