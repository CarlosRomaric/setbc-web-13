<?php

namespace App\Services\MobileMoney;

use RuntimeException;

/**
 * Le numéro Mobile Money EST le téléphone du producteur : le premier code y est
 * déjà arrivé, un second SMS au même téléphone serait facturé sans rien prouver.
 */
class MobileMoneyCodeNotNeededException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("Le numéro Mobile Money est celui du producteur : un seul code suffit.");
    }
}
