<?php

namespace App\Services\Chargement;

use RuntimeException;

/** Le TPE a envoyé un chargement_id qui n'existe pas. */
class ChargementIntrouvable extends RuntimeException
{
}
