<?php

namespace App\Tables;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Le navigateur a tenté d'écrire une propriété déclarée dans BaseTable::$locked. */
final class LockedPropertyException extends HttpException
{
    public function __construct(string $component, string $property)
    {
        parent::__construct(403, "Propriété verrouillée : {$component}::\${$property}");
    }
}
