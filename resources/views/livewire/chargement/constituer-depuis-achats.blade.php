@php
    $kg = function ($valeur) {
        return number_format((float) $valeur, 2, ',', ' ');
    };
    $champ = 'appearance-none block w-full bg-gray-100 text-gray-700 border rounded py-2 px-3 leading-tight focus:outline-none focus:bg-white';
    $etiquette = 'block uppercase tracking-wide text-gray-700 text-xs font-bold mb-2';
@endphp

<div class="py-4">

    {{-- Barre du haut --}}
    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 pb-4">
        <a href="{{ route('backend.chargements.index') }}" class="text-sm font-semibold" style="color: #063844;">
            <i class="fa fa-arrow-left"></i> Liste des chargements
        </a>
        <span class="text-xs text-gray-500">
            Mode <b>Constituer depuis les achats</b> : les sacs sont choisis dans les achats enregistrés, sans scan.
        </span>
    </div>

    {{-- En-tête du chargement --}}
    <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-5 mb-5">
        <div class="flex items-center gap-2 mb-4 pb-3 border-b border-gray-100">
            <span class="flex items-center justify-center w-7 h-7 rounded-lg" style="background-color: #f0f5e8;">
                <i class="fa fa-truck text-xs" style="color: #678635;"></i>
            </span>
            <span class="text-xs font-bold uppercase tracking-widest" style="color: #063844;">
                {{ $chargement ? 'Chargement ' . $chargement->reference : 'Nouveau chargement' }}
            </span>
        </div>

        @if($chargement)
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5 text-sm">
                <div><span class="{{ $etiquette }}">Produit</span>{{ optional($chargement->speculation)->speculation_name }}</div>
                <div><span class="{{ $etiquette }}">Certification</span>{{ optional($chargement->certification)->name ?? '-' }}</div>
                <div><span class="{{ $etiquette }}">Magasin</span>{{ optional($chargement->storages->first())->name ?? '-' }}</div>
                <div><span class="{{ $etiquette }}">Quantité à charger (KG)</span>{{ $kg($chargement->quantity) }}</div>
                <div><span class="{{ $etiquette }}">Campagne</span>{{ optional($chargement->year)->name ?? '-' }}</div>
            </div>
        @else
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div>
                    <label class="{{ $etiquette }}" for="speculation">Produit</label>
                    <select id="speculation" wire:model="speculation" class="{{ $champ }}">
                        <option value="">Sélectionnez un produit</option>
                        @foreach($speculations as $produit)
                            <option value="{{ $produit->id }}">{{ $produit->speculation_name }}</option>
                        @endforeach
                    </select>
                    @error('speculation_id') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $etiquette }}" for="certification">Certification</label>
                    <select id="certification" wire:model="certification" class="{{ $champ }}">
                        <option value="">Sélectionnez une certification</option>
                        @foreach($certifications as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                    @error('certification_id') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $etiquette }}" for="storage_id">Magasin</label>
                    <select id="storage_id" wire:model="storage_id" class="{{ $champ }}">
                        <option value="">Sélectionnez un magasin</option>
                        @foreach($magasins as $item)
                            <option value="{{ $item->id }}">{{ $item->name }}</option>
                        @endforeach
                    </select>
                    @error('storage_id') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label class="{{ $etiquette }}" for="quantity">Quantité à charger (KG)</label>
                    <input id="quantity" wire:model.lazy="quantity" type="number" step="1" min="1" inputmode="numeric" class="{{ $champ }}">
                    @error('quantity') <p class="text-red-500 text-sm">{{ $message }}</p> @enderror
                    @if($resume['sacs'] > 0)
                        <button type="button" wire:click="utiliserLePoidsSelectionne" class="mt-1 text-xs underline" style="color: #678635;">
                            Utiliser le poids sélectionné ({{ $kg($resume['poids']) }} kg)
                        </button>
                    @endif
                </div>
            </div>
            @if($speculation && ! $campagneDuChargement)
                <p class="mt-3 text-sm text-red-500">Aucune campagne en cours pour ce produit : aucun chargement ne peut être créé.</p>
            @endif
        @endif
    </div>

    @if(! empty($refuses))
        <div class="mb-5 px-6 py-4 rounded-xl border border-red-200 bg-red-50 text-sm text-red-700">
            <p class="font-bold mb-2">Sacs refusés à la validation, retirés de la sélection :</p>
            <ul class="list-disc pl-5">
                @foreach($refuses as $code => $motif)
                    <li><span class="font-mono">{{ $code }}</span> — {{ $motif }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(is_null($achats))
        <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-10 text-center text-gray-500">
            @if($chargement)
                Ce chargement n'a pas de certification : modifiez-le pour la choisir, puis revenez le compléter.
            @else
                Choisissez un produit et une certification pour afficher les achats de cette certification dont des sacs restent à charger.
            @endif
        </div>
    @else
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-5">

        {{-- ===================== Achats éligibles ===================== --}}
        <div class="xl:col-span-2">

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-5 mb-5">
                <div class="flex items-center gap-2 mb-4 pb-3 border-b border-gray-100">
                    <span class="flex items-center justify-center w-7 h-7 rounded-lg" style="background-color: #f0f5e8;">
                        <i class="fa fa-filter text-xs" style="color: #678635;"></i>
                    </span>
                    <span class="text-xs font-bold uppercase tracking-widest" style="color: #063844;">Filtres</span>
                </div>
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div>
                        <label class="{{ $etiquette }}">Délégué</label>
                        <select wire:model="delegue" class="{{ $champ }}">
                            <option value="">Tous</option>
                            @foreach($delegues as $item)
                                <option value="{{ $item->id }}">{{ $item->firstname }} {{ $item->lastname }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Certification</label>
                        <p class="py-2 text-sm text-gray-700" title="Seuls les achats de la certification du chargement sont proposés.">
                            {{ $certificationDuChargement }} <span class="text-gray-400">(celle du chargement)</span>
                        </p>
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Date de début</label>
                        <input type="date" wire:model="dateDebut" class="{{ $champ }}">
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Date de fin</label>
                        <input type="date" wire:model="dateFin" class="{{ $champ }}">
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Référence achat</label>
                        <input type="text" wire:model.debounce.500ms="reference" placeholder="P-…, DV-…" class="{{ $champ }}">
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Producteur</label>
                        <input type="text" wire:model.debounce.500ms="producteur" placeholder="Identifiant ou nom" class="{{ $champ }}">
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Réception magasin</label>
                        <select wire:model="magasin" class="{{ $champ }}">
                            <option value="">Toutes</option>
                            @foreach($magasins as $item)
                                <option value="{{ $item->id }}">Réceptionné à {{ $item->name }}</option>
                            @endforeach
                            <option value="{{ \App\Services\Chargement\SacsChargeables::NON_RECEPTIONNE }}">Non réceptionné</option>
                        </select>
                    </div>
                    <div>
                        <label class="{{ $etiquette }}">Campagne</label>
                        <select wire:model="campagne" class="{{ $champ }}">
                            <option value="">{{ optional($campagneDuChargement)->name ?? 'Campagne du chargement' }}</option>
                            <option value="{{ \App\Services\Chargement\SacsChargeables::TOUTES_CAMPAGNES }}">Toutes les campagnes du produit</option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 mt-5 pt-4 border-t border-gray-100 text-sm">
                    <div class="flex flex-wrap gap-6">
                        <span><b>{{ $totaux['achats'] }}</b> achat(s)</span>
                        <span><b>{{ $totaux['sacs'] }}</b> sac(s) disponible(s)</span>
                        <span><b>{{ $kg($totaux['poids']) }}</b> kg théoriques</span>
                    </div>
                    <button type="button" class="btn-primary" wire:click="selectionnerTousLesResultats" wire:loading.attr="disabled"
                        @if($totaux['sacs'] === 0) disabled @endif>
                        Sélectionner tous les résultats filtrés
                    </button>
                </div>
            </div>

            <div class="bg-white rounded-xl shadow-sm border border-gray-100 overflow-x-auto">
                @if(! empty($achatsCoches))
                    <div class="flex flex-wrap items-center justify-between gap-2 px-4 py-3 border-b border-gray-100 bg-green-50 text-sm">
                        <span>
                            <b>{{ count($achatsCoches) }}</b> achat(s) coché(s)
                            @if($tousCoches)
                                <span class="text-xs text-gray-500">— tous les achats filtrés, toutes pages confondues</span>
                            @endif
                        </span>
                        <div class="flex gap-2">
                            <button type="button" wire:click="decocherAchats" class="px-3 py-1 text-xs font-semibold border border-gray-400 rounded bg-white">
                                Tout décocher
                            </button>
                            <button type="button" wire:click="ajouterAchatsCoches" wire:loading.attr="disabled" class="px-3 py-1 text-xs font-semibold border border-gray-400 rounded shadow btn-green">
                                Ajouter les achats cochés
                            </button>
                        </div>
                    </div>
                @endif
                <table class="min-w-full text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-600">
                        <tr>
                            <th class="px-4 py-3 w-8">
                                <input type="checkbox" wire:model="tousCoches"
                                    title="Cocher tous les achats filtrés, toutes pages confondues"
                                    @if($totaux['sacs'] === 0) disabled @endif>
                            </th>
                            <th class="px-4 py-3 text-left">Achat</th>
                            <th class="px-4 py-3 text-left">Délégué</th>
                            <th class="px-4 py-3 text-left">Producteur</th>
                            <th class="px-4 py-3 text-left">Certification</th>
                            <th class="px-4 py-3 text-right">Sacs</th>
                            <th class="px-4 py-3 text-right">Poids dispo. (kg)</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @forelse($achats as $achat)
                            @php
                                $dejaPris = $selectionParAchat[$achat['id']] ?? 0;
                                $restants = max(0, $achat['sacs_disponibles'] - $dejaPris);
                                $ouvert = $achatOuvert === $achat['id'];
                            @endphp
                            <tr wire:key="achat-{{ $achat['id'] }}" class="{{ $ouvert ? 'bg-green-50' : '' }}">
                                <td class="px-4 py-3">
                                    @if($restants > 0)
                                        <input type="checkbox" wire:model="achatsCoches" value="{{ $achat['id'] }}">
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-semibold">{{ $achat['reference'] }}</div>
                                    <div class="text-xs text-gray-500">{{ $achat['date'] }}</div>
                                </td>
                                <td class="px-4 py-3">{{ $achat['delegue'] }}</td>
                                <td class="px-4 py-3">{{ $achat['producteur'] }}</td>
                                <td class="px-4 py-3">{{ $achat['certification'] ?? '-' }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    <b>{{ $achat['sacs_disponibles'] }}</b> / {{ $achat['sacs_total'] }}
                                    @if($achat['sacs_indisponibles'] > 0)
                                        <div class="text-xs text-gray-500">{{ $achat['sacs_indisponibles'] }} déjà chargé(s)</div>
                                    @endif
                                    @if($dejaPris > 0)
                                        <div class="text-xs" style="color: #678635;">{{ $dejaPris }} sélectionné(s)</div>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">{{ $kg($achat['poids_disponible']) }}</td>
                                <td class="px-4 py-3 text-right whitespace-nowrap">
                                    @if($restants > 0)
                                        <button type="button" wire:click="ajouterAchat('{{ $achat['id'] }}')" class="px-3 py-1 font-semibold border border-gray-400 rounded shadow btn-green">
                                            Tout l'achat ({{ $restants }})
                                        </button>
                                    @else
                                        <span class="px-3 py-1 text-xs font-semibold" style="color: #678635;"><i class="fa fa-check"></i> Sélectionné</span>
                                    @endif
                                    <button type="button" wire:click="ouvrirAchat('{{ $achat['id'] }}')" class="px-3 py-1 ml-1 font-semibold border border-gray-400 rounded shadow">
                                        {{ $ouvert ? 'Fermer' : 'Détail' }}
                                    </button>
                                </td>
                            </tr>

                            @if($ouvert)
                                <tr wire:key="detail-{{ $achat['id'] }}">
                                    <td colspan="8" class="px-4 py-4 bg-gray-50">
                                        @if(is_null($detail))
                                            <p class="text-red-500">Cet achat n'est pas dans votre périmètre.</p>
                                        @else
                                            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                                                <span class="text-xs font-bold uppercase tracking-widest" style="color: #063844;">
                                                    Sacs de l'achat {{ $achat['reference'] }}
                                                </span>
                                                <div class="flex gap-2">
                                                    <button type="button" wire:click="cocherTout" class="px-3 py-1 text-xs font-semibold border border-gray-400 rounded bg-white">
                                                        Tout cocher (disponibles)
                                                    </button>
                                                    <button type="button" wire:click="ajouterCoches" class="px-3 py-1 text-xs font-semibold border border-gray-400 rounded shadow btn-green">
                                                        Ajouter les sacs cochés
                                                    </button>
                                                </div>
                                            </div>
                                            <table class="min-w-full text-xs bg-white border border-gray-100">
                                                <thead class="text-gray-600 uppercase">
                                                    <tr>
                                                        <th class="px-3 py-2 w-8"></th>
                                                        <th class="px-3 py-2 text-left">Scellé</th>
                                                        <th class="px-3 py-2 text-right">Poids (kg)</th>
                                                        <th class="px-3 py-2 text-left">État</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-100">
                                                    @foreach($detail as $sac)
                                                        @php
                                                            $dansLaSelection = isset($selection[$sac['code']]);
                                                            $nonRecreable = isset($nonRecreables[$sac['code']]);
                                                        @endphp
                                                        <tr wire:key="sac-{{ $sac['code'] }}">
                                                            <td class="px-3 py-2">
                                                                @if($sac['etat'] === \App\Services\Chargement\SacsChargeables::DISPONIBLE && ! $dansLaSelection && ! $nonRecreable)
                                                                    <input type="checkbox" wire:model.defer="coches" value="{{ $sac['code'] }}">
                                                                @endif
                                                            </td>
                                                            <td class="px-3 py-2 font-mono">{{ $sac['code'] }}</td>
                                                            <td class="px-3 py-2 text-right">{{ $kg($sac['poids']) }}</td>
                                                            <td class="px-3 py-2">
                                                                @if($dansLaSelection)
                                                                    <span class="font-semibold" style="color: #678635;">Sélectionné (brouillon)</span>
                                                                    <button type="button" wire:click="retirerSac('{{ $sac['code'] }}')" class="ml-2 underline text-red-600">Retirer</button>
                                                                @elseif($sac['etat'] === \App\Services\Chargement\SacsChargeables::DISPONIBLE && $nonRecreable)
                                                                    <span class="text-red-600">Scellé absent de la base, code non conforme : ne peut pas être chargé</span>
                                                                @elseif($sac['etat'] === \App\Services\Chargement\SacsChargeables::DISPONIBLE)
                                                                    <span class="text-gray-700">Disponible</span>
                                                                @elseif($sac['etat'] === \App\Services\Chargement\SacsChargeables::CHARGE)
                                                                    <span class="text-gray-500">Chargé — {{ $sac['chargement'] ?? 'chargement supprimé' }}</span>
                                                                @else
                                                                    <span class="text-yellow-700">En cours de chargement — {{ $sac['chargement'] }}</span>
                                                                @endif
                                                            </td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        @endif
                                    </td>
                                </tr>
                            @endif
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-10 text-center text-gray-500">
                                    Aucun achat avec des sacs à charger ne correspond à ces filtres.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
                <div class="px-4 py-3">
                    {{ $achats->links() }}
                </div>
            </div>
        </div>

        {{-- ===================== Résumé du chargement ===================== --}}
        <div>
            <div class="bg-white rounded-xl shadow-sm border border-gray-100 px-6 py-5 xl:sticky xl:top-4">
                <div class="flex items-center justify-between mb-4 pb-3 border-b border-gray-100">
                    <span class="text-xs font-bold uppercase tracking-widest" style="color: #063844;">Chargement en constitution</span>
                    @if($resume['sacs'] > 0)
                        <button type="button" wire:click="viderSelection" class="text-xs underline text-red-600"
                            onclick="confirm('Vider toute la sélection ?') || event.stopImmediatePropagation()">Tout retirer</button>
                    @endif
                </div>

                <dl class="grid grid-cols-2 gap-3 text-sm mb-4">
                    <dt class="text-gray-500">Délégués</dt><dd class="text-right font-bold">{{ count($resume['delegues']) }}</dd>
                    <dt class="text-gray-500">Achats</dt><dd class="text-right font-bold">{{ count($resume['achats']) }}</dd>
                    <dt class="text-gray-500">Sacs</dt><dd class="text-right font-bold">{{ $resume['sacs'] }}</dd>
                    <dt class="text-gray-500">Poids théorique</dt><dd class="text-right font-bold">{{ $kg($resume['poids']) }} kg</dd>
                    <dt class="text-gray-500">Quantité demandée</dt><dd class="text-right">{{ $resume['cible'] > 0 ? $kg($resume['cible']) . ' kg' : '-' }}</dd>
                    <dt class="text-gray-500">Écart</dt>
                    <dd class="text-right {{ $resume['ecart'] < 0 ? 'text-red-600' : '' }}">{{ $resume['cible'] > 0 ? $kg($resume['ecart']) . ' kg' : '-' }}</dd>
                </dl>

                @foreach($resume['avertissements'] as $avertissement)
                    <p class="mb-2 px-3 py-2 text-xs rounded bg-yellow-50 border border-yellow-200 text-yellow-800">
                        <i class="fa fa-exclamation-triangle"></i> {{ $avertissement }}
                    </p>
                @endforeach

                @if(! empty($resume['delegues']))
                    <p class="{{ $etiquette }} mt-4">Par délégué</p>
                    <ul class="mb-4 text-sm divide-y divide-gray-100">
                        @foreach($resume['delegues'] as $id => $delegue)
                            <li class="flex items-center justify-between py-1">
                                <span>{{ $delegue['nom'] ?: '-' }} <span class="text-xs text-gray-500">— {{ $delegue['sacs'] }} sac(s), {{ $kg($delegue['poids']) }} kg</span></span>
                                <button type="button" wire:click="retirerDelegue('{{ $id }}')" class="text-xs underline text-red-600">Retirer</button>
                            </li>
                        @endforeach
                    </ul>

                    <p class="{{ $etiquette }}">Par achat</p>
                    <ul class="mb-4 text-sm divide-y divide-gray-100 max-h-64 overflow-y-auto">
                        @foreach($resume['achats'] as $id => $item)
                            <li class="flex items-center justify-between py-1">
                                <span>{{ $item['reference'] }} <span class="text-xs text-gray-500">— {{ $item['sacs'] }} sac(s), {{ $kg($item['poids']) }} kg</span></span>
                                <button type="button" wire:click="retirerAchat('{{ $id }}')" class="text-xs underline text-red-600">Retirer</button>
                            </li>
                        @endforeach
                    </ul>

                    <p class="{{ $etiquette }}">Scellés ({{ $resume['sacs'] }})</p>
                    <div class="mb-4 max-h-80 overflow-y-auto border border-gray-100 rounded">
                        <table class="min-w-full text-xs">
                            <thead class="bg-gray-50 text-gray-600 uppercase sticky top-0">
                                <tr>
                                    <th class="px-2 py-2 text-left">Scellé</th>
                                    <th class="px-2 py-2 text-right">Poids (kg)</th>
                                    <th class="px-2 py-2"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($scellesSelectionnes as $fiche)
                                    <tr wire:key="scelle-{{ $fiche['code'] }}">
                                        <td class="px-2 py-1">
                                            <div class="font-mono">{{ $fiche['code'] }}</div>
                                            <div class="text-gray-500">{{ $fiche['reference'] }}</div>
                                        </td>
                                        <td class="px-2 py-1 text-right whitespace-nowrap">{{ $kg($fiche['poids']) }}</td>
                                        <td class="px-2 py-1 text-right">
                                            <button type="button" wire:click="retirerSac('{{ $fiche['code'] }}')" class="underline text-red-600">Retirer</button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot class="bg-gray-50 font-bold">
                                <tr>
                                    <td class="px-2 py-2">Total</td>
                                    <td class="px-2 py-2 text-right whitespace-nowrap">{{ $kg($resume['poids']) }}</td>
                                    <td></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                @endif

                <button type="button" class="btn-primary w-full" wire:click="valider" wire:loading.attr="disabled"
                    onclick="confirm('Valider ce chargement ? Les sacs sélectionnés ne seront plus disponibles pour un autre chargement.') || event.stopImmediatePropagation()"
                    @if($resume['sacs'] === 0) disabled @endif>
                    <span wire:loading wire:target="valider" class="custom-loader"> Validation en cours ...</span>
                    <span wire:loading.remove wire:target="valider">Valider le chargement</span>
                </button>
            </div>
        </div>
    </div>
    @endif
</div>
