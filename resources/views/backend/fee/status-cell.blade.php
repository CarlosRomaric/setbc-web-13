{{-- L'état du barème : un seul est « En vigueur » à la fois ; les autres sont des
     traces de l'historique, plus affichées dans l'application mobile. --}}
@if ($row->is_active)
    <span style="background:#e9f0da; color:#4d6b10; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px;">En vigueur</span>
@else
    <span style="background:#eceff0; color:#6a7c81; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px;">Historique</span>
@endif
