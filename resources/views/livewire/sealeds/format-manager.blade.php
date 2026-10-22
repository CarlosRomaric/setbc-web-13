<div class="py-4 space-y-6" x-data x-on:sealed-format-editor.window="$nextTick(() => $refs.formatHeading.focus())">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-gray-900">Règles des scellés</h1>
            <p class="text-sm text-gray-700 mt-1">Définissez les formats acceptés et les coopératives qui peuvent les utiliser.</p>
        </div>
        <a href="{{ route('backend.sealeds.index') }}" class="btn btn-secondary">Gestion des scellés</a>
    </div>

    @if (session()->has('formatSaved'))
        <div class="alert alert-success" role="status">{{ session('formatSaved') }}</div>
    @endif

    <section class="bg-white border border-gray-200 rounded-lg p-4" aria-labelledby="format-list-title">
        <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
            <h2 id="format-list-title" class="text-lg font-semibold text-gray-900">Règles disponibles</h2>
            <button type="button" wire:click="create" class="btn btn-primary" wire:loading.attr="disabled">Nouvelle règle</button>
        </div>
        <div class="overflow-x-auto">
            <table class="table w-full text-sm">
                <caption class="sr-only">Règles de validation des scellés et nombre de coopératives habilitées</caption>
                <thead>
                    <tr>
                        <th scope="col" class="text-left">ID</th>
                        <th scope="col" class="text-left">Regex</th>
                        <th scope="col" class="text-left">Nombre de coopératives</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($formats as $format)
                        <tr wire:key="format-{{ $format->id }}" class="{{ $editingCode === $format->code ? 'bg-gray-100' : '' }}">
                            <th scope="row" class="text-left font-medium">
                                <button type="button" wire:click="edit('{{ $format->code }}')" class="font-mono text-left break-all underline" aria-label="Modifier la règle {{ $format->name }}, identifiant {{ $format->id }}" wire:loading.attr="disabled">{{ $format->id }}</button>
                            </th>
                            <td><code class="break-all">{{ $format->regex }}</code></td>
                            <td>{{ $format->authorizations_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-8 text-center text-gray-700">Aucune règle configurée. Créez une règle pour habiliter des coopératives.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $formats->links() }}</div>
    </section>

    <section class="bg-white border border-gray-200 rounded-lg p-4" aria-labelledby="format-form-title">
        <h2 id="format-form-title" x-ref="formatHeading" tabindex="-1" class="text-lg font-semibold text-gray-900">{{ $editingCode ? 'Modifier la règle' : 'Nouvelle règle' }}</h2>
        <p class="text-sm text-gray-700 mt-1 mb-5">La règle enregistrée s’applique aux prochains scans, achats et synchronisations des coopératives sélectionnées.</p>

        <form wire:submit.prevent="save">
            @if ($errors->any())
                <div class="alert alert-danger mb-4" role="alert">La règle n’a pas été enregistrée. Corrigez les champs signalés ci-dessous.</div>
            @endif
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                <div class="space-y-4">
                    <div>
                        <label for="format-name" class="block font-medium text-sm mb-1">Nom de la règle</label>
                        <input id="format-name" type="text" wire:model.defer="name" class="form-control" maxlength="100" required autocomplete="off" placeholder="Ex. Année, pays et numéro d’ordre">
                        @error('name') <p class="text-red-700 text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="format-regex" class="block font-medium text-sm mb-1">Expression régulière (regex)</label>
                        <textarea id="format-regex" wire:model.defer="regex" class="form-control font-mono" rows="3" maxlength="1000" required spellcheck="false" aria-describedby="regex-help regex-error" placeholder="Ex. ^[0-9]{11}$"></textarea>
                        <p id="regex-help" class="text-sm text-gray-700 mt-1">Sans délimiteurs : commencez par <code>^</code> et terminez par <code>$</code>. La regex doit reconnaître les bornes de chaque plage.</p>
                        @error('regex') <p id="regex-error" class="text-red-700 text-sm mt-1">{{ $message }}</p> @enderror
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="format-length" class="block font-medium text-sm mb-1">Nombre de chiffres</label>
                            <input id="format-length" type="number" wire:model.defer="length" class="form-control" min="1" max="18" required @if($editingCode) readonly @endif aria-describedby="length-help">
                            <p id="length-help" class="text-sm text-gray-700 mt-1">La longueur reste fixe après la création. Le format historique à 14 chiffres garde ses règles.</p>
                            @error('length') <p class="text-red-700 text-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="format-prefix" class="block font-medium text-sm mb-1">Chiffres du préfixe commun</label>
                            <input id="format-prefix" type="number" wire:model.defer="prefixLength" class="form-control" min="0" max="18" required aria-describedby="prefix-help">
                            <p id="prefix-help" class="text-sm text-gray-700 mt-1">Ex. 4 pour le préfixe année + pays : <code>2501</code>.</p>
                            @error('prefixLength') <p class="text-red-700 text-sm mt-1">{{ $message }}</p> @enderror
                        </div>
                    </div>
                    <fieldset>
                        <legend class="font-medium text-sm mb-2">Plages de scellés acceptées</legend>
                        <p class="text-sm text-gray-700 mb-3">Saisissez les bornes complètes, en conservant les zéros initiaux.</p>
                        @error('ranges') <p class="text-red-700 text-sm mb-2">{{ $message }}</p> @enderror
                        @foreach ($ranges as $index => $range)
                            <div wire:key="format-range-{{ $index }}" class="mb-4">
                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                                    <div>
                                        <label for="range-from-{{ $index }}" class="block text-sm mb-1">Début de plage {{ $index + 1 }}</label>
                                        <input id="range-from-{{ $index }}" type="text" inputmode="numeric" wire:model.defer="ranges.{{ $index }}.from" class="form-control font-mono" maxlength="18" required>
                                    </div>
                                    <div>
                                        <label for="range-to-{{ $index }}" class="block text-sm mb-1">Fin de plage {{ $index + 1 }}</label>
                                        <input id="range-to-{{ $index }}" type="text" inputmode="numeric" wire:model.defer="ranges.{{ $index }}.to" class="form-control font-mono" maxlength="18" required>
                                    </div>
                                </div>
                                @error('ranges.'.$index.'.from') <p class="text-red-700 text-sm mt-1">{{ $message }}</p> @enderror
                                @error('ranges.'.$index.'.to') <p class="text-red-700 text-sm mt-1">{{ $message }}</p> @enderror
                                @if (count($ranges) > 1)
                                    <button type="button" wire:click="removeRange({{ $index }})" class="btn btn-secondary btn-sm mt-2" aria-label="Retirer la plage {{ $index + 1 }}">Retirer cette plage</button>
                                @endif
                            </div>
                        @endforeach
                        @if (count($ranges) < 50)
                            <button type="button" wire:click="addRange" class="btn btn-secondary btn-sm">Ajouter une plage</button>
                        @endif
                    </fieldset>
                </div>

                <fieldset class="min-w-0">
                    <legend class="font-medium text-sm">Coopératives habilitées</legend>
                    <p class="text-sm text-gray-700 mt-1 mb-3">Seules les coopératives cochées pourront utiliser cette règle.</p>
                    @error('cooperativeIds') <p class="text-red-700 text-sm mb-2">{{ $message }}</p> @enderror
                    @error('cooperativeIds.*') <p class="text-red-700 text-sm mb-2">{{ $message }}</p> @enderror

                    <div class="mb-4">
                        <label for="cooperative-search" class="block text-sm mb-1">Rechercher une coopérative</label>
                        <input id="cooperative-search" type="search" wire:model.debounce.350ms="cooperativeSearch" wire:keydown.enter.prevent="$refresh" class="form-control" maxlength="100" placeholder="Nom, référence ou sigle" autocomplete="off" aria-describedby="cooperative-search-help">
                        <p id="cooperative-search-help" class="text-sm text-gray-700 mt-1">25 premiers résultats. Affinez la recherche pour retrouver une coopérative.</p>
                    </div>
                    <div class="max-h-64 overflow-y-auto border border-gray-200 rounded p-3 space-y-3">
                        @forelse ($cooperatives as $coop)
                            <label class="flex items-start gap-3 cursor-pointer" for="coop-result-{{ $coop->id }}" wire:key="coop-result-{{ $coop->id }}">
                                <input id="coop-result-{{ $coop->id }}" type="checkbox" wire:model="cooperativeIds" value="{{ $coop->id }}" class="mt-1">
                                <span class="text-sm"><span class="block font-medium">{{ $coop->name }}</span><span class="text-gray-700">{{ $coop->reference }}</span></span>
                            </label>
                        @empty
                            <p class="text-sm text-gray-700">Aucune coopérative trouvée pour cette recherche.</p>
                        @endforelse
                    </div>
                    <h3 class="font-medium text-sm mt-5 mb-2" aria-live="polite">{{ $selectedCooperatives->count() }} coopérative(s) sélectionnée(s)</h3>
                    <div class="max-h-64 overflow-y-auto space-y-3">
                        @forelse ($selectedCooperatives as $coop)
                            <label class="flex items-start gap-3 cursor-pointer" for="coop-selected-{{ $coop->id }}" wire:key="coop-selected-{{ $coop->id }}">
                                <input id="coop-selected-{{ $coop->id }}" type="checkbox" wire:model="cooperativeIds" value="{{ $coop->id }}" class="mt-1">
                                <span class="text-sm">{{ $coop->name }} <span class="text-gray-700">({{ $coop->reference }})</span></span>
                            </label>
                        @empty
                            <p class="text-sm text-gray-700">Aucune coopérative sélectionnée. La règle sera conservée sans habilitation.</p>
                        @endforelse
                    </div>
                </fieldset>
            </div>
            <div class="flex flex-wrap items-center gap-3 mt-6 pt-4 border-t border-gray-200">
                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save">
                    <span wire:loading.remove wire:target="save">Enregistrer la règle et les habilitations</span>
                    <span wire:loading wire:target="save">Enregistrement…</span>
                </button>
                @if ($editingCode)
                    <button type="button" wire:click="edit('{{ $editingCode }}')" class="btn btn-secondary" wire:loading.attr="disabled">Annuler les modifications</button>
                @endif
            </div>
        </form>
    </section>
</div>
