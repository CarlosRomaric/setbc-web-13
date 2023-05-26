<span class=" font-semibold px-4 py-2 mx-1">
    <?php
        $numeroTelephone =  $row->phone; // Numéro de téléphone sans formatage

        // Diviser la chaîne de caractères en groupes de deux chiffres
        $groupes = str_split($numeroTelephone, 2);
        
        // Joindre les groupes avec des espaces
        $numeroTelephoneFormate = implode(' ', $groupes);
    ?>
        {{ $numeroTelephoneFormate }}
</span>