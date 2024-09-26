<?php
//   $phrase = $row->name;
//   $mots = explode(' ', $phrase);
  
//   // if (count($mots) > 5) {
//   //     // Réinitialisez les mots après le 5ème mot pour revenir à la ligne
//   //     for ($i = 5; $i < count($mots); $i++) {
//   //         $mots[$i] = "<br>" . $mots[$i];
//   //     }
//   // }

//   if (count($mots) > 3) {
//     $premiereChaine = implode(' ', array_slice($mots, 0, 4));
//     $deuxiemeChaine = implode(' ', array_slice($mots, 4, 9));
//     $troisiemeChaine = implode(' ', array_slice($mots, 9));
//     $troisiemeChaine = "<br>" . $troisiemeChaine;
// } else {
//     $premiereChaine = $phrase;
//     $deuxiemeChaine = '';
// }
  
//   // Reconstituez la phrase
//  // $nouvellePhrase = implode(' ', $mots);
//    $nouvellePhrase = $premiereChaine.'  '.$deuxiemeChaine. ' '.$troisiemeChaine;
//   // dump($nouvellePhrase);

//   // $nombreDeMots = str_word_count($phrase);
//   // dump($nombreDeMots);

$phrase = $row->name;
$mots = explode(' ', $phrase);

// Vérifiez si le nombre de mots est supérieur ou égal à 5
if (count($mots) >= 5 * 3) {
    // Divisez les mots en trois parties de cinq mots chacune
    $premiereChaine = implode(' ', array_slice($mots, 0, 5));
    $deuxiemeChaine = implode(' ', array_slice($mots, 5, 5));
    $troisiemeChaine = implode(' ', array_slice($mots, 10, 5));
} elseif (count($mots) >= 5 * 2) {
    // Si le nombre de mots est supérieur ou égal à 10 mais inférieur à 15
    $premiereChaine = implode(' ', array_slice($mots, 0, 5));
    $deuxiemeChaine = implode(' ', array_slice($mots, 5, 5));
    $troisiemeChaine = implode(' ', array_slice($mots, 10));
} elseif (count($mots) >= 5) {
    // Si le nombre de mots est supérieur ou égal à 5 mais inférieur à 10
    $premiereChaine = implode(' ', array_slice($mots, 0, 5));
    $deuxiemeChaine = implode(' ', array_slice($mots, 5));
    $troisiemeChaine = '';
} else {
    // Si le nombre de mots est inférieur à 5
    $premiereChaine = $phrase;
    $deuxiemeChaine = $troisiemeChaine = '';
}

// Reconstituez les phrases
$nouvellePhrase = $premiereChaine . '<br>' . $deuxiemeChaine . '<br>' . $troisiemeChaine;

?>

<div class="flex flex-row w-90 overflow-hidden">

 {{-- <p class="overflow-ellipsis whitespace-no-wrap" style="overflow-wrap: break-word;">
   
  </p> --}}
  <div class="flex flex-row text-cent">
      <div class="flex flex-col px">
          <div class="text-md font-bolder"><b> <?php  echo $nouvellePhrase; ?></b></div>
      </div>
  </div>
</div>

