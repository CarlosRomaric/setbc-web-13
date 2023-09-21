<span class=" font-semibold px-4 py-2 mx-1">
    <?php
       //dd($row);
       if (isset($row->sender) || isset($row->sender)) {
            $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage
            
            // Extraire les 3 premiers chiffres
            $firstThreeDigits = substr($numeroTelephone, 0, 3);

            // Extraire les chiffres restants
            $remainingDigits = substr($numeroTelephone, 3);

            // Diviser la chaîne de caractères en groupes de trois chiffres
            $groupes = str_split($remainingDigits, 2);
            // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
       }else {
            $numeroTelephone =  $row->phone;
            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
           
             // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
       }
        

        
        
       
    ?>
    <div class="">
               @if(!$row->is_active)
                    <b class="text-red-500">{{ $numeroTelephoneFormate }}</b>
               @else
                     {{ $numeroTelephoneFormate }}
               @endif
         
    </div>
       
</span>