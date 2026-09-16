<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Création des scellés à l'usage
    |--------------------------------------------------------------------------
    |
    | Un scellé scanné qui n'existe pas dans la table « sealeds » est créé à la
    | volée, déjà « USED », si son code respecte la structure officielle :
    |
    |     <DR : 2 chiffres> <campagne : 4 chiffres> <séquence : 8 chiffres>
    |
    | La DR doit être l'identifiant d'une délégation existante (lu en base, pas
    | ici), la campagne doit figurer dans la liste ci-dessous. La séquence est
    | gardée telle que scannée.
    |
    | ⚠️ POURQUOI : les carnets sont distribués et utilisés avant que le lot soit
    | créé dans SETBC. Sans cette règle, chaque achat sur un tel scellé échouait
    | (dépôt vente) ou laissait un scellé faussement « NO USED ».
    |
    | ⚠️ NE PAS CONFONDRE avec config('campagnes.codes') : cette liste-là pilote
    | l'endpoint /scelles-series/infos, dont la DERNIÈRE entrée est renvoyée aux
    | anciennes applications comme campagne en cours. Y ajouter des campagnes à
    | venir changerait ce que reçoivent les terminaux.
    |
    */

    'campaign_codes' => explode(',', env('SETBC_SCELLES_CAMPAGNES', '2324,2425,2526,2627,2728')),

    /*
    | Au-delà de « plus grande séquence officielle du préfixe + marge », un
    | scellé créé à l'usage est signalé « hors plage » dans le rapport quotidien
    | (probable erreur de lecture). Il est créé quand même : la marge alerte,
    | elle ne bloque pas.
    */
    'hors_plage_marge' => (int) env('SETBC_SCELLES_HORS_PLAGE_MARGE', 20000),

];
