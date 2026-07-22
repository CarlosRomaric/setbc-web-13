<div class="w-full" style="max-width:1100px; margin:0 auto;">

    {{-- =====================================================================
         FORMULAIRE — ajouter ou modifier une question
    ===================================================================== --}}
    <div class="bg-white rounded-lg shadow p-6 mb-8">
        <h2 class="text-lg font-bold text-gray-800 mb-1">
            {{ $editingId ? 'Modifier la question' : 'Ajouter une question' }}
        </h2>
        <p class="text-sm text-gray-500 mb-5">
            La question apparaîtra dans le guide, pour les publics que vous cochez.
        </p>

        <form wire:submit.prevent="save">
            {{-- Question --}}
            <div class="mb-4">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2">Question</label>
                <input type="text" wire:model.defer="question" placeholder="Ex. : Comment enregistrer un achat ?"
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('question') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white">
                @error('question') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Réponse --}}
            <div class="mb-4">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2">Réponse</label>
                <textarea wire:model.defer="answer" rows="5" placeholder="La réponse, en langage simple. Les retours à la ligne sont conservés."
                    class="appearance-none block w-full bg-gray-100 text-gray-700 border{{ $errors->has('answer') ? ' border-red-500' : '' }} rounded py-3 px-4 leading-tight focus:outline-none focus:bg-white"></textarea>
                @error('answer') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Publics --}}
            <div class="mb-4">
                <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2">Publics concernés</label>
                <div class="flex flex-wrap gap-4">
                    @foreach ($audiences as $key => $label)
                        <label class="inline-flex items-center gap-2 text-sm text-gray-700">
                            <input type="checkbox" wire:model.defer="selectedAudiences" value="{{ $key }}"
                                   class="rounded border-gray-300">
                            <span>{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                @error('selectedAudiences') <p class="text-red-500 text-sm mt-1">{{ $message }}</p> @enderror
            </div>

            {{-- Ordre + Actif --}}
            <div class="flex flex-wrap items-end gap-6 mb-5">
                <div>
                    <label class="block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2">Ordre d'affichage</label>
                    <input type="number" min="0" wire:model.defer="position"
                        class="appearance-none block w-32 bg-gray-100 text-gray-700 border rounded py-2 px-4 leading-tight focus:outline-none focus:bg-white">
                    <p class="text-xs text-gray-400 mt-1">Plus petit = plus haut</p>
                </div>
                <label class="inline-flex items-center gap-2 text-sm text-gray-700 mb-1">
                    <input type="checkbox" wire:model.defer="isActive" class="rounded border-gray-300">
                    <span>Publiée (visible dans le guide)</span>
                </label>
            </div>

            <div class="flex items-center gap-3">
                <button type="submit" class="btn-primary" style="background:#678635; border-color:#678635;">
                    {{ $editingId ? 'Enregistrer les modifications' : 'Ajouter la question' }}
                </button>
                @if ($editingId)
                    <button type="button" wire:click="cancelEdit" class="text-gray-600 text-sm font-semibold">Annuler</button>
                @endif
            </div>
        </form>
    </div>

    {{-- =====================================================================
         LISTE — toutes les questions
    ===================================================================== --}}
    <div class="bg-white rounded-lg shadow p-6">
        <h2 class="text-lg font-bold text-gray-800 mb-4">
            Questions ({{ $questions->count() }})
        </h2>

        @if ($questions->isEmpty())
            <p class="text-sm text-gray-500">Aucune question pour le moment. Ajoutez-en une ci-dessus.</p>
        @else
            <div style="overflow-x:auto;">
                <table class="w-full text-sm" style="border-collapse:collapse;">
                    <thead>
                        <tr class="text-left text-gray-500 uppercase text-xs">
                            <th class="py-2 pr-3" style="border-bottom:2px solid #e4eaeb;">Question</th>
                            <th class="py-2 px-3" style="border-bottom:2px solid #e4eaeb;">Publics</th>
                            <th class="py-2 px-3" style="border-bottom:2px solid #e4eaeb;">Ordre</th>
                            <th class="py-2 px-3" style="border-bottom:2px solid #e4eaeb;">État</th>
                            <th class="py-2 pl-3 text-right" style="border-bottom:2px solid #e4eaeb;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($questions as $q)
                            <tr class="text-gray-700" wire:key="guide-q-{{ $q->id }}">
                                <td class="py-3 pr-3 align-top" style="border-bottom:1px solid #eef2f2; max-width:420px;">
                                    {{ $q->question }}
                                </td>
                                <td class="py-3 px-3 align-top" style="border-bottom:1px solid #eef2f2;">
                                    @foreach ($q->audienceKeys() as $key)
                                        <span class="inline-block" style="background:#eef3e2; color:#4d6b10; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px; margin:0 4px 4px 0;">{{ $audiences[$key] ?? $key }}</span>
                                    @endforeach
                                </td>
                                <td class="py-3 px-3 align-top" style="border-bottom:1px solid #eef2f2;">{{ $q->position }}</td>
                                <td class="py-3 px-3 align-top" style="border-bottom:1px solid #eef2f2;">
                                    @if ($q->is_active)
                                        <span style="background:#e9f0da; color:#4d6b10; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px;">Publiée</span>
                                    @else
                                        <span style="background:#eceff0; color:#6a7c81; font-size:11px; font-weight:700; padding:2px 8px; border-radius:10px;">Masquée</span>
                                    @endif
                                </td>
                                <td class="py-3 pl-3 align-top text-right whitespace-nowrap" style="border-bottom:1px solid #eef2f2;">
                                    @if ($confirmingDeleteId === $q->id)
                                        <span class="text-xs text-gray-500 mr-1">Supprimer ?</span>
                                        <button wire:click="delete('{{ $q->id }}')" class="text-red-600 font-semibold text-xs">Oui</button>
                                        <button wire:click="cancelDelete" class="text-gray-500 text-xs ml-1">Non</button>
                                    @else
                                        <button wire:click="edit('{{ $q->id }}')" class="text-xs font-semibold" style="color:#678635;">Éditer</button>
                                        <button wire:click="toggleActive('{{ $q->id }}')" class="text-gray-600 text-xs ml-3">
                                            {{ $q->is_active ? 'Masquer' : 'Publier' }}
                                        </button>
                                        <button wire:click="confirmDelete('{{ $q->id }}')" class="text-red-600 text-xs ml-3">Supprimer</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
