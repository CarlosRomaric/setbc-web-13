<?php
// Comptez le nombre de mots dans la chaîne
$nombreDeMots = str_word_count($row->title);

// Si le nombre de mots est supérieur à 10, insérez <br> après le 10ème mot
if ($nombreDeMots > 10) {
    $mots = explode(' ', $row->title);
    $nouvelleChaine = implode(' ', array_slice($mots, 0, 10)) . '<br>' . implode(' ', array_slice($mots, 10));
} else {
    $nouvelleChaine = $row->title;
}
?>

<div class="flex flex-row ">
  <p class="w-50" style="word-wrap: break-word;">
    {{ $nouvelleChaine  }}
  </p>
</div>

