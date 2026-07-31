{{-- Les publics ciblés par la question, sous forme de pastilles. --}}
<div>
    @foreach ($keys as $key)
        <span class="inline-block" style="background:#eef3e2; color:#4d6b10; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px; margin:0 4px 4px 0;">
            {{ $audiences[$key] ?? $key }}
        </span>
    @endforeach
</div>
