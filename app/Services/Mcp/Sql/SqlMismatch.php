<?php

namespace App\Services\Mcp\Sql;

use RuntimeException;

/**
 * À la confirmation, une instruction a changé un autre nombre de lignes qu'à la répétition : tout a été annulé.
 */
class SqlMismatch extends RuntimeException
{
}
