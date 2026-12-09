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

    /*
    |--------------------------------------------------------------------------
    | Plafonds de SMS
    |--------------------------------------------------------------------------
    |
    | Le délai ci-dessus limite le rythme, pas le total. Ces deux plafonds bornent
    | le harcèlement d'un numéro et la facture SMS. Ils comptent ensemble le code
    | du producteur et celui du numéro Mobile Money : une confirmation complète
    | coûte donc 2 SMS au délégué.
    |
    */

    'max_sms_per_number_per_day' => env('OTP_MAX_SMS_PER_NUMBER_PER_DAY', 10),

    'max_sms_per_delegate_per_hour' => env('OTP_MAX_SMS_PER_DELEGATE_PER_HOUR', 60),

    /*
    |--------------------------------------------------------------------------
    | Exiger le second code, envoyé au numéro Mobile Money
    |--------------------------------------------------------------------------
    |
    | false : le second code n'est exigé que s'il a été envoyé. Les applications
    |         mobiles déjà installées, qui ne le connaissent pas, continuent de
    |         fonctionner.
    | true  : il est exigé pour toute confirmation, sauf si le numéro Mobile Money
    |         est le téléphone du producteur.
    |
    | Le parcours send, verify, send-mobile-money, verify-mobile-money a besoin de
    | true : avec false, verify enregistre le numéro sans attendre le second code.
    |
    | ⚠️ À passer à true dès que TOUS les délégués ont la nouvelle version mobile,
    | pas avant : l'ancienne ne lit pas « confirmed » et lancerait un achat refusé.
    | Tant que c'est false, le second contrôle se contourne en ne le demandant pas.
    |
    */

    'require_mobile_money_code' => (bool) env('OTP_REQUIRE_MOBILE_MONEY_CODE', false),

    /*
    |--------------------------------------------------------------------------
    | Renvoyer le code dans la réponse de l'API — POUR LES TESTS UNIQUEMENT
    |--------------------------------------------------------------------------
    |
    | Quand ce réglage est actif, POST /api/v1/mobile-money/otp/send ajoute le
    | code en clair dans « data.otp_code ». Les testeurs de la Qualité peuvent
    | ainsi dérouler le parcours complet sans attendre un SMS, ni disposer du
    | téléphone du producteur.
    |
    | ⚠️ CE RÉGLAGE EST SANS EFFET EN PRODUCTION, ET C'EST DÉLIBÉRÉ.
    |
    | Le code part sur le téléphone DU PRODUCTEUR, jamais sur le numéro Mobile
    | Money saisi. C'est ce qui prouve que le producteur est présent et d'accord.
    | S'il figurait aussi dans la réponse, l'application du délégué l'aurait
    | directement : un délégué pourrait alors confirmer seul un numéro Mobile
    | Money — y compris le sien — et détourner le paiement d'un producteur qui
    | n'aurait rien reçu ni rien su.
    |
    | Mettre OTP_EXPOSE_CODE=true dans le .env de production ne suffit donc PAS :
    | le contrôleur vérifie AUSSI l'environnement. Il faut les deux, et l'un des
    | deux ne peut pas être vrai en production. Un test le vérifie
    | (MobileMoneyOtpSendTest).
    |
    */

    'expose_code' => (bool) env('OTP_EXPOSE_CODE', false),

];
