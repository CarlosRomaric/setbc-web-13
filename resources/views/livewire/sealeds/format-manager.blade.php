<div class="sf-screen">
    <header class="sf-page-header">
        <div>
            <a href="{{ route('backend.sealeds.index') }}" class="sf-back"><i class="fas fa-arrow-left" aria-hidden="true"></i> Gestion des scellés</a>
            <h1>Règles des scellés</h1>
            <p>Les formats acceptés et les coopératives autorisées à les utiliser.</p>
        </div>
        <button type="button" wire:click="$emit('openModal', 'sealeds.edit-sealed-format')" class="sf-button sf-button-primary">
            <i class="fas fa-plus" aria-hidden="true"></i> Ajouter une règle
        </button>
    </header>

    @if (session()->has('formatSaved'))
        <div class="sf-success" role="status"><i class="fas fa-check-circle" aria-hidden="true"></i> {{ session('formatSaved') }}</div>
    @endif

    <section class="sf-list" aria-labelledby="sf-list-title">
        <div class="sf-toolbar">
            <div class="sf-list-heading">
                <h2 id="sf-list-title">Règles disponibles</h2>
                <span class="sf-total">{{ $formats->total() }}</span>
            </div>
            <div class="sf-search">
                <i class="fas fa-search" aria-hidden="true"></i>
                <label for="sf-rule-search" class="sr-only">Rechercher une règle par nom ou regex</label>
                <input id="sf-rule-search" type="search" wire:model.debounce.350ms="search" placeholder="Rechercher par nom ou regex…" maxlength="100" autocomplete="off">
                <span wire:loading wire:target="search" class="sf-search-loading" role="status"><span class="sr-only">Recherche en cours</span><i class="fas fa-circle-notch fa-spin" aria-hidden="true"></i></span>
            </div>
        </div>
        <div class="sf-table-wrap" wire:loading.class="sf-pending" wire:target="search,gotoPage,nextPage,previousPage">
            <table class="sf-table">
                <caption class="sr-only">ID, regex et nombre de coopératives habilitées pour chaque règle. Les actions permettent de modifier ou supprimer une règle.</caption>
                <thead><tr>
                    <th scope="col">ID</th>
                    <th scope="col">Regex</th>
                    <th scope="col" class="sf-count-column">Nombre de coopératives</th>
                    <th scope="col" class="sf-actions-column"><span class="sr-only">Actions</span></th>
                </tr></thead>
                <tbody>
                    @forelse ($formats as $format)
                        <tr wire:key="format-{{ $format->id }}">
                            <th scope="row" class="sf-identity">
                                <span class="sf-rule-name">{{ $format->name }}</span>
                                <code>{{ $format->id }}</code>
                            </th>
                            <td data-label="Regex"><code class="sf-regex">{{ $format->regex }}</code></td>
                            <td data-label="Coopératives" class="sf-count-column">@if ($format->applies_to_all)<span class="sf-count sf-count-active">Toutes</span>@else<span class="sf-count {{ $format->authorizations_count ? 'sf-count-active' : '' }}">{{ $format->authorizations_count }}</span>@endif</td>
                            <td class="sf-row-actions">
                                <button type="button" wire:click="$emit('openModal', 'sealeds.edit-sealed-format', {{ json_encode(['code' => $format->code]) }})" class="sf-button sf-button-small" aria-label="Modifier la règle {{ $format->name }}"><i class="far fa-edit" aria-hidden="true"></i><span>Modifier</span></button>
                                <button type="button" wire:click="$emit('openModal', 'sealeds.delete-sealed-format', {{ json_encode(['code' => $format->code]) }})" class="sf-icon-button sf-icon-danger" aria-label="Supprimer la règle {{ $format->name }}" title="Supprimer la règle"><i class="far fa-trash-alt" aria-hidden="true"></i></button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="sf-empty-cell">
                            <div class="sf-empty">
                                <i class="fas fa-barcode" aria-hidden="true"></i>
                                <h3>{{ $search ? 'Aucune règle trouvée' : 'Votre première règle de scellés' }}</h3>
                                <p>{{ $search ? 'Essayez un autre nom ou un extrait de la regex.' : 'Ajoutez un format puis choisissez les coopératives habilitées à l’utiliser.' }}</p>
                                @if ($search)
                                    <button type="button" wire:click="$set('search', '')" class="sf-button">Effacer la recherche</button>
                                @else
                                    <button type="button" wire:click="$emit('openModal', 'sealeds.edit-sealed-format')" class="sf-button sf-button-primary">Ajouter une règle</button>
                                @endif
                            </div>
                        </td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <footer class="sf-list-footer">
            <p>{{ $formats->total() }} règle(s) {{ $search ? 'correspondante(s)' : 'configurée(s)' }}</p>
            <div>{{ $formats->links() }}</div>
        </footer>
    </section>
</div>
