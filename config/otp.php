<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Longueur du code
    |--------------------------------------------------------------------------
    |
    | 5 chiffres, soit 90 000 combinaisons (10000 à 99999).
    |
    | Ce nombre peut sembler faible, et il le serait — SANS le compteur d'essais
    | ci-dessous. Avec 3 essais, un attaquant qui tente au hasard a 3 chances sur
    | 90 000 de tomber juste, soit 0,003 %. Ce n'est donc PAS la longueur du code
    | qui protège, c'est la limite d'essais. Si vous augmentez « max_attempts »,
    | augmentez la longueur en conséquence.
    |
    */

    'length' => 5,

    /*
    |--------------------------------------------------------------------------
    | Durée de validité, en minutes
    |--------------------------------------------------------------------------
    |
    | 15 minutes : le réseau SMS peut être lent à livrer en zone rurale, et le
    | producteur doit avoir le temps de lire son message puis de dicter le code au
    | délégué. Trop court, et on paie un second SMS pour rien.
    |
    | Cette durée s'applique AUSSI après vérification : un code confirmé il y a
    | trois semaines n'autorise pas un paiement aujourd'hui. Entre la confirmation
    | et l'achat, il ne s'écoule normalement que quelques secondes.
    |
    */

    'ttl_minutes' => env('OTP_TTL_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Nombre d'essais de vérification
    |--------------------------------------------------------------------------
    |
    | C'est LA protection du dispositif (voir « length »). Passé ce nombre, le code
    | est mort : il faut en redemander un. Ne le montez pas sans réfléchir.
    |
    */

    'max_attempts' => env('OTP_MAX_ATTEMPTS', 3),

    /*
    |--------------------------------------------------------------------------
    | Délai minimal entre deux envois, en secondes
    |--------------------------------------------------------------------------
    |
    | Empêche qu'on puisse déclencher des SMS en rafale — par accident (le délégué
    | appuie trois fois) comme volontairement (harceler un numéro, ou vider le
    | crédit SMS de la plateforme). Chaque SMS est facturé.
    |
    */

    'resend_delay_seconds' => env('OTP_RESEND_DELAY_SECONDS', 60),

];
