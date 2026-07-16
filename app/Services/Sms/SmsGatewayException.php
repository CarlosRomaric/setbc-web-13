<?php

namespace App\Services\Sms;

use RuntimeException;

/**
 * La passerelle SMS n'a pas pu prendre en charge le message.
 *
 * Cette exception existe pour qu'un échec d'envoi soit IMPOSSIBLE à ignorer par
 * mégarde. Le code appelant doit soit la rattraper et répondre honnêtement, soit
 * la laisser remonter — mais il ne peut pas continuer comme si le SMS était parti.
 *
 * C'est l'inverse exact de SendSmsJob, qui fait « catch (Exception) { Log::error }
 * » : l'erreur y est enterrée dans un fichier de log que personne ne lit, et
 * l'appelant croit que tout va bien.
 */
class SmsGatewayException extends RuntimeException
{
}
