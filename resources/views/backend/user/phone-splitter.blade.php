<span class=" font-semibold px-4 py-2 mx-1">
    <?php
       //dd($row);
       if (isset($row->sender)) {
            $numeroTelephone =  $row->sender; // Numéro de téléphone sans formatage
            
             // Vérifier si le numéro commence par "225" et le formater en conséquence
               if (substr($numeroTelephone, 0, 3) === "225") {
                    $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
               }
            // Extraire les 3 premiers chiffres
          //   $firstThreeDigits = substr($numeroTelephone, 0, 3);

          //   // Extraire les chiffres restants
          //   $remainingDigits = substr($numeroTelephone, 3);

          //   // Diviser la chaîne de caractères en groupes de trois chiffres
          //   $groupes = str_split($remainingDigits, 2);
          //   // Joindre les groupes avec des espaces
          //   $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
          $groupes = str_split($numeroTelephone, 2);
           
          // Joindre les groupes avec des espaces
         $numeroTelephoneFormate = implode(' ', $groupes);

       }elseif(isset($row->receiver)){
          $numeroTelephone =  $row->receiver; // Numéro de téléphone sans formatage
            
          // Vérifier si le numéro commence par "225" et le formater en conséquence
            if (substr($numeroTelephone, 0, 3) === "225") {
                 $numeroTelephone = substr($numeroTelephone, 3); // Supprimer "225"
            }
         // Extraire les 3 premiers chiffres
       //   $firstThreeDigits = substr($numeroTelephone, 0, 3);

       //   // Extraire les chiffres restants
       //   $remainingDigits = substr($numeroTelephone, 3);

       //   // Diviser la chaîne de caractères en groupes de trois chiffres
       //   $groupes = str_split($remainingDigits, 2);
       //   // Joindre les groupes avec des espaces
       //   $numeroTelephoneFormate = $firstThreeDigits . ' ' . implode(' ', $groupes);
       $groupes = str_split($numeroTelephone, 2);
        
       // Joindre les groupes avec des espaces
      $numeroTelephoneFormate = implode(' ', $groupes);
       }else {
            $numeroTelephone =  $row->phone;
            // Diviser la chaîne de caractères en groupes de deux chiffres
            $groupes = str_split($numeroTelephone, 2);
           
             // Joindre les groupes avec des espaces
            $numeroTelephoneFormate = implode(' ', $groupes);
       }

       if(isset($row->number_simbox)){
          $numeroTelephone =  $row->number_simbox;
          // Diviser la chaîne de caractères en groupes de deux chiffres
          $groupes = str_split($numeroTelephone, 2);
         
           // Joindre les groupes avec des espaces
          $numeroTelephoneFormate = implode(' ', $groupes);
       }
        
    ?>
    <div class="">
     
               @if(isset($row->is_active) && (!$row->is_active)) 
                    <b class="text-red-500">{{ $numeroTelephoneFormate }}</b>
               @else
                     {{ $numeroTelephoneFormate }}
               @endif

    </div>
       
</span>