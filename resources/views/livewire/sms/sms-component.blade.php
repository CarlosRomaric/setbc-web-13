<div>
    
    @if(isset($balance_sms) && !empty($balance_sms))
            <p>{{ $balance_sms }}</p>
        @else
            <p>Service Indisponible</p>
    @endif
</div>