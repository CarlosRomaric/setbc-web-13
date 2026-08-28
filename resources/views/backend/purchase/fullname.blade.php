<div class="flex flex-row">

    <div class="flex flex-col">
        <div class="font-bold text-md">{{$row->farmer->lastname}}</div>
        <div class="text-md">{{ $row->farmer->firstname }}</div>

        {{--
            LE CONTACT DU PRODUCTEUR, sous son nom (colonne « Producteur/Contact »).

            Mis en forme par format_phone(), qui groupe les chiffres par paires
            — « 05 76 91 99 99 » — la facon dont un numero ivoirien se lit et se
            dicte au telephone. Un numero qui ne fait pas dix chiffres ressort
            TEL QUEL : le decouper quand meme laisserait croire qu'on tient un
            numero valide alors que la donnee est incomplete.

            Le gris et le « whitespace-nowrap » le distinguent du nom sans le
            faire disparaitre, et empechent qu'une colonne etroite coupe le
            numero en deux morceaux.
        --}}
        <div class="text-md text-gray-600 whitespace-nowrap">
            {{ $row->farmer->phone ? format_phone($row->farmer->phone) : '—' }}
        </div>
    	@if(auth()->user()->isAdmin())
            <div class="py-2">
                <hr>
            </div>
            @if ($row->farmer->agribusiness_id)
                <div class="text-md">COOPERATIVE</div>
                <div class="text-md">{{ $row->farmer->agribusiness ? $row->farmer->agribusiness->sigle : "" }}</div>
            @endif
            @if ($row->farmer->buyer_id)
                <div class="text-md">ACHETEUR</div>
                <div class="text-md">{{ $row->farmer->buyer ? ($row->farmer->buyer->name ?: "{$row->farmer->buyer->lastname} {$row->farmer->buyer->firstname}") : "" }}</div>
            @endif
        @endif
    </div>
</div>
