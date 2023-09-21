<?php
 $date = date('d-m-Y', strtotime($row->created_at));
 $heure =  date('H:i:s', strtotime($row->created_at));
?>

<div class="">
    {{ $date }} <br> {{ $heure }}
</div>