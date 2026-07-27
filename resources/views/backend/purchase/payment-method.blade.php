{{--
    Badge « Mode de paiement » réutilisé par tous les tableaux d'historique.

    Attend $row = une ligne d'achat dont le SELECT contient au moins gateway et
    mobile_money_phone.

    Un achat Mobile Money (gateway = "MOBILE MONEY") porte, en plus du badge, le
    numéro vers lequel l'argent est parti — figé sur l'achat au moment de la
    transaction. Un achat Direct (gateway vide/NULL, ou achat antérieur à cette
    fonctionnalité) n'affiche que le badge.
--}}
@php
    $isMobileMoney = ($row->gateway ?? null) === \App\Models\Purchase::GATEWAY_MOBILE_MONEY;
@endphp
<div class="flex flex-col">
    <span class="inline-block px-2 py-1 text-xs font-bold text-center text-white uppercase rounded {{ $isMobileMoney ? 'bg-purple-600' : 'bg-gray-500' }}">
        {{ $isMobileMoney ? 'Mobile Money' : 'Direct' }}
    </span>
    @if ($isMobileMoney && !empty($row->mobile_money_phone))
        <span class="mt-1 text-xs text-gray-600">{{ $row->mobile_money_phone }}</span>
    @endif
</div>
