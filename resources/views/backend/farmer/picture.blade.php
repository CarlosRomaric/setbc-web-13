<div class="flex flex-row">
    @if ($row->picture)
        <div>
            <img style="width: 50px; height: 70px" src="{{ asset('storage/{$row->picture}') }}" alt="Photo du producteur">
            <br>
            {{$row->identifier}}
        </div>
    @else
        <div>
            <img style="width: 90px" src="{{ $row->civility=='F' ? 'https://www.brakebleeder.com/wp-content/uploads/2010/10/female-user-icon.png' : 'https://st3.depositphotos.com/9998432/13335/v/600/depositphotos_133354456-stock-illustration-default-placeholder-profile-icon.jpg'}}" alt="Photo du producteur">
			<br>
            {{$row->identifier}}
        </div>
    @endif
</div>
