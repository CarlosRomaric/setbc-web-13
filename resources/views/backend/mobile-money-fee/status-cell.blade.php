{{-- L'état de la règle : pastille verte « Active » ou grise « Désactivée ».
     Une règle désactivée n'est plus envoyée à l'application mobile. --}}
@if ($row->is_active)
    <span style="background:#e9f0da; color:#4d6b10; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px;">Active</span>
@else
    <span style="background:#eceff0; color:#6a7c81; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px;">Désactivée</span>
@endif
