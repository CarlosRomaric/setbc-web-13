{{-- Texte en gras, échappé ; en rouge quand $danger est vrai. --}}
<b class="{{ ($danger ?? false) ? 'text-red-500' : '' }}">{{ $value }}</b>
