<div class="flex flex-col">
	<div class="text-md">
		<!-- {{ $row->type }} -->
		@if($row->origin=="ONLINE")
			EN LIGNE
		@else
			HORS LIGNE
		@endif
	</div>
	<div class="text-md {{ $row->status == 'IMPAYE' ? 'text-red-600' : 'text-green-600' }}">{{ $row->status == 'IMPAYE' ? 'EN COURS' : 'PAYE' }}</div>
</div>
