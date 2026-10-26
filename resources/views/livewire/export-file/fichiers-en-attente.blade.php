<div>
    @if($fichiers->isNotEmpty())
        <div class="p-4 my-4 text-sm text-yellow-800 border border-yellow-300 rounded-lg bg-yellow-50">
            <p class="mb-2 font-semibold">
                {{ $fichiers->count() > 1 ? 'Des exports n\'ont pas pu vous être envoyés par mail' : 'Un export n\'a pas pu vous être envoyé par mail' }}
                : {{ $fichiers->count() > 1 ? 'ils sont prêts' : 'il est prêt' }} ici.
            </p>
            <ul class="space-y-1">
                @foreach($fichiers as $fichier)
                    <li>
                        <a href="{{ route('backend.export-files.download', $fichier) }}" class="font-semibold underline">
                            {{ $fichier->filename }}
                        </a>
                        <span class="text-yellow-700">— disponible jusqu'au {{ $fichier->expires_at->format('d/m/Y') }}</span>
                    </li>
                @endforeach
            </ul>
        </div>
    @endif
</div>
