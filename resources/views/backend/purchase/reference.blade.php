{{--
    Référence de l'achat, puis sa date et son heure sur DEUX lignes distinctes.

    Les trois informations restent dans une colonne « flex-col » : chacune occupe
    sa propre ligne, et l'heure se lit sous la date plutôt qu'à sa suite. Sur une
    liste dense, l'œil descend une colonne bien plus vite qu'il ne parcourt une
    ligne pour y trouver la coupure entre la date et l'heure.
--}}
<div class="flex flex-col">
    <div class="font-bold text-md">{{ $row->reference }}</div>
    <div class="text-md">{{ date('d-m-Y', strtotime($row->created_at)) }}</div>
    <div class="text-md">{{ date('H:i:s', strtotime($row->created_at)) }}</div>
</div>
