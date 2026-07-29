{{--
    Colonne « Montant réglé : carte / espèce (FCFA) ».

    Deux parcours possibles :
    - Achat MOBILE MONEY : on montre le montant versé sur le compte Mobile Money
      du producteur (deposit_amount) et la part réglée en espèces (cash_amount).
    - Achat classique : on garde l'affichage historique carte (amount_push) / espèces.

    La part espèces vient de cash_amount dans LES DEUX cas : c'est la colonne qui
    porte cette information depuis que le mobile la transmet.
--}}
@php
    // Logo de l'opérateur Mobile Money, choisi d'après le préfixe du numéro
    // destinataire (07 Orange, 05 MTN, 01 Moov). Null si opérateur non reconnu.
    $mmLogos = [
        \App\Models\Purchase::MM_OPERATOR_ORANGE => 'orange.jpeg',
        \App\Models\Purchase::MM_OPERATOR_MTN    => 'mtn.jpeg',
        \App\Models\Purchase::MM_OPERATOR_MOOV   => 'moov.jpeg',
    ];
    $mmOperator = $row->isMobileMoney() ? $row->mobileMoneyOperator() : null;
    $mmLogo = $mmOperator ? ($mmLogos[$mmOperator] ?? null) : null;
@endphp
<div class="flex flex-col items-center">
    @if($row->isMobileMoney())

        <div class="font-bold uppercase" style="display: flex; color:#678635;" title="Montant sur compte Mobile Money{{ $mmOperator ? ' — '.$mmOperator : '' }}">
            @if($mmLogo)
                <img width="30px" style="margin: 5px" src="{{ asset('assets/images/'.$mmLogo) }}" alt="{{ $mmOperator }}">
            @else
                <i class="fa fa-mobile" style="margin: 5px; font-size: 24px;" aria-hidden="true"></i>
            @endif
            <span style="padding: 10px;">{{ format_amount($row->deposit_amount) }}</span>
        </div>
        <div class="font-bold text-blue-600 uppercase" style="display: flex;" title="Montant en espèces">
            <img width="30px" style="margin: 5px" src="{{asset('assets/images/cash.png')}}" alt="cash">
            <span style="padding: 10px;;color:#678635">{{ format_amount($row->cash_amount) }}</span>
        </div>

    @else

        <div class="font-bold text-green-600 uppercase" style="display: flex;">
            <img width="30px" style="margin: 5px;color:#678635" src="{{asset('assets/images/carte.png')}}" alt="carte"><span style="padding: 10px;">

            {{ format_amount($row->amount_push) }}


        </div>
        <div class="font-bold text-blue-600 uppercase" style="display: flex;">
            <img width="30px" style="margin: 5px" src="{{asset('assets/images/cash.png')}}" alt="cash">  <span style="padding: 10px;;color:#678635">

        @if(!empty($row->depotventes->toArray()))
              {{ format_amount($row->cash_amount) }}
        @else
              {{ (($totalAmount = format_amount($row->purchaseItems->reduce(function ($total, $item) { return $total + $item->amount; }, 0) - $row->amount_push)) < 0) ? "En Attente de Synchronisation" : $totalAmount }}
        @endif

        </div>

    @endif
</div>
