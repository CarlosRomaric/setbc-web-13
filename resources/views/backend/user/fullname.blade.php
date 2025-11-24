<div class="flex flex-row">
    <div class="flex flex-col px-4">
    <?php
        $numeroTelephone =  $row->phone; // Numéro de téléphone sans formatage

        // Diviser la chaîne de caractères en groupes de deux chiffres
        $groupes = str_split($numeroTelephone, 2);
        
        // Joindre les groupes avec des espaces
        $numeroTelephoneFormate = implode(' ', $groupes);
    ?>
    @if(!$row->is_active)
        <div class="text-md text-red-500 font-bold">{{ "{$row->lastname} {$row->firstname}" }}</div>
        @if ($row->type == "ACHETEUR" || $row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE"   || $row->type == "PISTEUR")
            @if ($row->type == "ACHETEUR")
				<div class="text-md">{{ $numeroTelephoneFormate }}</div>
                <div class="text-md">{{ $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "" }}</div>
            @endif
            @if ($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR")
				<div class="text-md">{{ $numeroTelephoneFormate }}</div>
				
                <!-- <div class="text-md">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div> -->
            @endif
            @if ($row->type == "DELEGUE")
                <!-- <div class="text-md" style="font-size:12px">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div> -->
            @endif
            @if ($row->type == "PISTEUR")
                <div class="text-md">{{ $row->buyer ? ($row->buyer->type . ': ' . ($row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname)) : '' }}</div>
            @endif
        @endif
    @else   
    <div class="text-md font-bold">{{ "{$row->lastname} {$row->firstname}" }}</div>
        @if ($row->type == "ACHETEUR" || $row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR" || $row->type == "DELEGUE"   || $row->type == "PISTEUR")
            @if ($row->type == "ACHETEUR")
				<div class="text-md">{{ $numeroTelephoneFormate }}</div>
                <div class="text-md">{{ $row->buyer ? ($row->buyer->name ?: "{$row->buyer->lastname} {$row->buyer->firstname}") : "" }}</div>
            @endif
            @if ($row->type == "COOPERATIVE" || $row->type=="COOPERATIVE-SUPERVISEUR")
				<div class="text-md">{{ $numeroTelephoneFormate }}</div>
				
                <!-- <div class="text-md">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div> -->
            @endif
            @if ($row->type == "DELEGUE")
                <!-- <div class="text-md" style="font-size:12px">{{ $row->agribusiness ? $row->agribusiness->sigle : "" }}</div> -->
            @endif
            @if ($row->type == "PISTEUR")
                <div class="text-md">{{ $row->buyer ? ($row->buyer->type . ': ' . ($row->buyer->name ?? $row->buyer->firstname.' '.$row->buyer->lastname)) : '' }}</div>
            @endif
        @endif
    @endif
    </div>
</div>
