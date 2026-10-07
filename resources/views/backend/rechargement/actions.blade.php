<div class="flex flex-row text-center">

    @if(isset($nameOne) && !empty($nameOne))
    <a class="flex items-center text-center my-2 mx-1" onclick="Livewire.emit('openModal', 'rechargement.rechargement-reclamation', {{ json_encode(['rechargementId' => $row->id, 'typeRechargement'=>$typeRechargement]) }})">
                <span class="bg-white btn-green hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1">
                    {{ $nameOne }} <i class='fa fa-exclamation-circle' ></i>
                </span>
    </a>
    @endif

    {{--
        LE BOUTON DE RELANCE NE S'AFFICHE QUE SI LA DEMANDE N'EST PAS PARTIE.

        ⚠️ LA CONDITION EST PORTÉE PAR LE MODÈLE, pas écrite ici : elle exige que
        l'issue de l'envoi ait été OBSERVÉE, et pas seulement que la colonne vaille
        0. Sans cela, le bouton apparaîtrait sur toutes les demandes antérieures à
        cette fonctionnalité — dont le passé n'a jamais été renseigné — et
        proposerait de réapprovisionner une coopérative déjà servie.

        La confirmation est native et volontairement sèche : le clic déclenche un
        mouvement d'argent, il ne doit pas pouvoir partir d'un geste distrait.
    --}}
    @if($row->peutEtreRelancee())
        <div class="flex items-center text-center my-2 mx-1"
             x-data="{ enCours: false }"
             wire:key="relance-{{ $row->id }}">
            <button type="button"
                    x-bind:disabled="enCours"
                    @click="if (window.confirm('Représenter cette demande de {{ format_amount($row->supply_amount) }} FCFA au système de paiement ?')) { enCours = true; $wire.relancer('{{ $row->id }}') }"
                    class="bg-white hover:bg-gray-100 text-gray-800 font-semibold py-2 px-4 border border-gray-400 cursor-pointer outline-none focus:shadow-outline rounded shadow mx-1 disabled:opacity-50 disabled:cursor-not-allowed">
                <span x-show="!enCours">Relancer <i class="fa fa-redo"></i></span>
                <span x-show="enCours" x-cloak>Envoi…</span>
            </button>
        </div>
    @endif
</div>
