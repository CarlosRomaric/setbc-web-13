<?php

namespace App\Services\Mcp\Sql;

use InvalidArgumentException;

/**
 * La requête (ou la proposition) est refusée. Le message, en anglais comme les
 * autres messages des outils, dit pourquoi : Claude le lit pour corriger.
 */
class SqlRefused extends InvalidArgumentException
{
}
