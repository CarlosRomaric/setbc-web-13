<?php
  $phrase = $row->title;
  $mots = explode(' ', $phrase);
  
  // if (count($mots) > 5) {
  //     // Réinitialisez les mots après le 5ème mot pour revenir à la ligne
  //     for ($i = 5; $i < count($mots); $i++) {
  //         $mots[$i] = "<br>" . $mots[$i];
  //     }
  // }

  if (count($mots) > 3) {
    $premiereChaine = implode(' ', array_slice($mots, 0, 3));
    $deuxiemeChaine = implode(' ', array_slice($mots, 3));
    $deuxiemeChaine = "<br>" . $deuxiemeChaine;
} else {
    $premiereChaine = $phrase;
    $deuxiemeChaine = '';
}
  
  // Reconstituez la phrase
 // $nouvellePhrase = implode(' ', $mots);
   $nouvellePhrase = $premiereChaine.'  '.$deuxiemeChaine;
  // dump($nouvellePhrase);

  // $nombreDeMots = str_word_count($phrase);
  // dump($nombreDeMots);
?>
<div class="flex flex-row w-90 overflow-hidden">

  <p class="overflow-ellipsis whitespace-no-wrap" style="overflow-wrap: break-word;">
    <?php  echo $nouvellePhrase; ?>
  </p>

</div>

