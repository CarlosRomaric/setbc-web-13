<div class="sf-dialog sf-delete-dialog">
    <header class="sf-modal-header"><div><h2>Supprimer cette règle ?</h2><p>Les habilitations associées seront retirées.</p></div><button type="button" wire:click="$emit('closeModal')" class="sf-icon-button" aria-label="Fermer la confirmation" wire:loading.attr="disabled" wire:target="delete"><i class="fas fa-times" aria-hidden="true"></i></button></header>
    <div class="sf-delete-body">
        <div class="sf-delete-rule"><strong>{{ $format->name }}</strong><code>{{ $format->regex }}</code></div>
        <p><strong>{{ $format->applies_to_all ? 'Toutes les coopératives' : $format->authorizations_count . ' coopérative(s)' }}</strong> perdront l’accès à cette règle. Les achats et scellés déjà enregistrés seront conservés.</p>
        <p class="sf-help">La règle sera retirée de la liste et des prochaines synchronisations mobiles.</p>
        <p class="sf-help">Les achats hors ligne en attente peuvent être refusés à leur synchronisation.</p>
    </div>
    <footer class="sf-modal-footer"><div class="sf-footer-actions"><button type="button" wire:click="$emit('closeModal')" class="sf-button" wire:loading.attr="disabled" wire:target="delete">Annuler</button><button type="button" wire:click="delete" class="sf-button sf-button-danger" wire:loading.attr="disabled" wire:target="delete"><span wire:loading.remove wire:target="delete">Supprimer la règle</span><span wire:loading wire:target="delete">Suppression…</span></button></div></footer>
</div>
