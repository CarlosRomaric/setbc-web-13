<?php

namespace App\Services\Mcp\Sql;

use RuntimeException;

/**
 * SQL Server a refusé l'instruction (colonne inconnue, conversion, droit refusé…). Rien n'a été modifié.
 */
class SqlFailed extends RuntimeException
{
}
