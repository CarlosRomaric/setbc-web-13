<div class="sf-dialog" x-data x-init="$nextTick(() => $refs.ruleName.focus())">
    <header class="sf-modal-header">
        <div>
            <h2>{{ $editingCode ? 'Modifier la règle' : 'Ajouter une règle' }}</h2>
            <p>Définissez le format, puis ses coopératives habilitées.</p>
        </div>
        <button type="button" wire:click="$emit('closeModal')" class="sf-icon-button" aria-label="Fermer le formulaire" wire:loading.attr="disabled" wire:target="save"><i class="fas fa-times" aria-hidden="true"></i></button>
    </header>
    <form wire:submit.prevent="save" novalidate>
        <div class="sf-tabs" aria-label="Sections du formulaire">
            <button type="button" wire:click="$set('tab', 'format')" class="sf-tab {{ $tab === 'format' ? 'sf-tab-active' : '' }}" aria-pressed="{{ $tab === 'format' ? 'true' : 'false' }}" aria-controls="sf-format-panel"><i class="fas fa-barcode" aria-hidden="true"></i> Format du scellé</button>
            <button type="button" wire:click="$set('tab', 'cooperatives')" class="sf-tab {{ $tab === 'cooperatives' ? 'sf-tab-active' : '' }}" aria-pressed="{{ $tab === 'cooperatives' ? 'true' : 'false' }}" aria-controls="sf-cooperatives-panel"><i class="far fa-building" aria-hidden="true"></i> Coopératives <span class="sf-tab-count">{{ $appliesToAll ? 'Toutes' : count((array) $cooperativeIds) }}</span></button>
        </div>
        <div class="sf-modal-body">
            @if ($errors->any())
                <div class="sf-error-summary" role="alert"><i class="fas fa-exclamation-circle" aria-hidden="true"></i> Corrigez les champs signalés avant d’enregistrer.</div>
            @endif
            <section id="sf-format-panel" @if($tab !== 'format') hidden @endif aria-label="Format du scellé">
                <div class="sf-field">
                    <label for="sf-format-name">Nom de la règle <span aria-hidden="true">*</span></label>
                    <input id="sf-format-name" x-ref="ruleName" type="text" wire:model.defer="name" maxlength="100" required autocomplete="off" placeholder="Ex. Année de commande, pays et séquence" @error('name') aria-invalid="true" aria-describedby="sf-name-error" @enderror>
                    @error('name') <p id="sf-name-error" class="sf-field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sf-field">
                    <div class="sf-label-line"><label for="sf-format-regex">Expression régulière <span aria-hidden="true">*</span></label><span class="sf-field-meta">Regex</span></div>
                    <textarea id="sf-format-regex" wire:model.defer="regex" rows="3" maxlength="1000" required spellcheck="false" placeholder="^[0-9]{11}$" aria-describedby="sf-regex-help sf-regex-error" @error('regex') aria-invalid="true" @enderror></textarea>
                    <p id="sf-regex-help" class="sf-help">Sans délimiteurs. Commencez par <code>^</code> et terminez par <code>$</code>.</p>
                    @error('regex') <p id="sf-regex-error" class="sf-field-error">{{ $message }}</p> @enderror
                </div>
                <div class="sf-field">
                    <label for="sf-format-length">Nombre de chiffres <span aria-hidden="true">*</span></label>
                    <input id="sf-format-length" type="number" wire:model.defer="length" min="1" max="18" required @if($editingCode) readonly @endif aria-describedby="sf-length-help">
                    <p id="sf-length-help" class="sf-help">{{ $editingCode ? 'La longueur de cette règle est fixe.' : 'De 1 à 18 chiffres. Le format historique à 14 chiffres reste protégé.' }}</p>
                    @error('length') <p class="sf-field-error">{{ $message }}</p> @enderror
                </div>
            </section>
            <section id="sf-cooperatives-panel" @if($tab !== 'cooperatives') hidden @endif aria-label="Coopératives habilitées">
                <div class="sf-field">
                    <label class="sf-cooperative-choice" for="sf-applies-to-all"><input id="sf-applies-to-all" type="checkbox" wire:model="appliesToAll" aria-describedby="sf-applies-to-all-help"><span><strong>Appliquer à toutes les coopératives</strong><small id="sf-applies-to-all-help">Y compris celles créées plus tard. La sélection ci-dessous est conservée et reprend effet si vous décochez.</small></span></label>
                </div>
                @if (! $appliesToAll)
                <div class="sf-cooperative-grid">
                    <div>
                        <h3 class="sf-subtitle">Rechercher des coopératives</h3>
                        <div class="sf-search sf-cooperative-search"><i class="fas fa-search" aria-hidden="true"></i><label for="sf-cooperative-search" class="sr-only">Nom, référence ou sigle de la coopérative</label><input id="sf-cooperative-search" type="search" wire:model.debounce.350ms="cooperativeSearch" wire:keydown.enter.prevent="$refresh" maxlength="100" autocomplete="off" placeholder="Nom, référence ou sigle…"></div>
                        <p class="sf-help">25 premiers résultats. La sélection reste conservée entre les recherches.</p>
                        <div class="sf-cooperative-results" wire:loading.class="sf-pending" wire:target="cooperativeSearch">
                            @forelse ($cooperatives as $coop)
                                <label class="sf-cooperative-choice" for="sf-coop-{{ $coop->id }}" wire:key="coop-{{ $coop->id }}"><input id="sf-coop-{{ $coop->id }}" type="checkbox" wire:model="cooperativeIds" value="{{ $coop->id }}"><span><strong>{{ $coop->name }}</strong><small>{{ $coop->reference }}</small></span></label>
                            @empty
                                <p class="sf-inline-empty">Aucune coopérative trouvée. Essayez une autre recherche.</p>
                            @endforelse
                        </div>
                    </div>
                    <div class="sf-selection">
                        <div class="sf-section-heading"><h3 class="sf-subtitle">Coopératives sélectionnées</h3><span class="sf-count sf-count-active" aria-live="polite">{{ count((array) $cooperativeIds) }}</span></div>
                        <p class="sf-help">Ces coopératives pourront utiliser cette règle.</p>
                        <div class="sf-selected-list">
                            @forelse ($selectedCooperatives as $coop)
                                <div class="sf-selected-cooperative" wire:key="selected-{{ $coop->id }}"><span><strong>{{ $coop->name }}</strong><small>{{ $coop->reference }}</small></span><button type="button" wire:click="removeCooperative('{{ $coop->id }}')" class="sf-icon-button" aria-label="Retirer {{ $coop->name }} de la sélection"><i class="fas fa-times" aria-hidden="true"></i></button></div>
                            @empty
                                <div class="sf-selection-empty"><i class="far fa-building" aria-hidden="true"></i><p>Aucune coopérative sélectionnée.</p><span>Vous pouvez enregistrer la règle sans habilitation et la compléter plus tard.</span></div>
                            @endforelse
                        </div>
                    </div>
                </div>
                @endif
                @error('cooperativeIds') <p class="sf-field-error" role="alert">{{ $message }}</p> @enderror
                @error('cooperativeIds.*') <p class="sf-field-error" role="alert">{{ $message }}</p> @enderror
            </section>
        </div>
        <footer class="sf-modal-footer">
            <span class="sf-footer-note">{{ $appliesToAll ? 'Toutes les coopératives habilitées à l’enregistrement' : count((array) $cooperativeIds) . ' coopérative(s) habilitée(s) à l’enregistrement' }}</span>
            <div class="sf-footer-actions"><button type="button" wire:click="$emit('closeModal')" class="sf-button" wire:loading.attr="disabled" wire:target="save">Annuler</button><button type="submit" class="sf-button sf-button-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ $editingCode ? 'Enregistrer les modifications' : 'Ajouter la règle' }}</span><span wire:loading wire:target="save">Enregistrement…</span></button></div>
        </footer>
    </form>
</div>
