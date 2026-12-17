<?php

namespace App\Http\Livewire\Farmer;

use App\Models\Farmer;
use App\Models\Purchase;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;
use Jantinnerezo\LivewireAlert\LivewireAlert;

/**
 * Les achats d'un producteur (fiche producteur), sur les campagnes ouvertes.
 *
 * La recherche n'est pas affichée : on filtre par le formulaire avancé
 * (AdvancedPurchaseFilter), qui envoie ses critères par « applyAdvancedFilters ».
 *
 * Corrigé en reprenant la table :
 *  - les critères avancés arrivaient du navigateur sans contrôle. Un tableau à
 *    la place d'un texte faisait planter la page ; ils sont filtrés (clés
 *    connues, textes, dates Y-m-d) ;
 *  - destroySelected() supprimait des ACHATS cochés sans droit : retirée.
 */
class PurchaseTable extends BaseTable
{
    use LivewireAlert;

    public $farmer;
    public $advancedFilters = [];
    public $perPage = 25;

    /** Le producteur est celui de la page ; les critères passent par applyAdvancedFilters(). */
    protected array $locked = ['farmer', 'advancedFilters'];

    protected $listeners = [
        'refreshList'          => '$refresh',
        'triggerExport'        => 'exportSelected',
        'applyAdvancedFilters' => 'applyAdvancedFilters',
        'resetAdvancedFilters' => 'resetAdvancedFilters',
        'resetPurchaseTable'   => 'resetTable',
    ];

    private const TYPES_ACHAT = ['TOUT', 'VENTE DIRECTE', 'DEPOT VENTE', 'PAIEMENT EN ATTENTE', 'PAIEMENT EFFECTUÉ', 'PAIEMENT NON EFFECTUÉ'];

    public function mount(Farmer $farmer)
    {
        $this->farmer = $farmer;
    }

    protected function perPageOptions(): array
    {
        return [25, 10, 50, 100];
    }

    protected function hasSearch(): bool
    {
        return false;
    }

    public function exportSelected()
    {
        $queryPurchase = [
            'farmer_id' => $this->farmer->id,
            'user_id' => auth()->user()->id,
            'agribusiness_id' => auth()->user()->agribusiness_id,
        ];

        $this->emit('openModal', 'farmer.purchase-excel', ['queryPurchase' => $queryPurchase]);
    }

    public function applyAdvancedFilters($filters): void
    {
        $this->advancedFilters = $this->nettoyerCriteres($filters);
        $this->resetPage();
    }

    public function resetAdvancedFilters(): void
    {
        $this->resetTable();
    }

    public function resetTable(): void
    {
        $this->advancedFilters = [];
        $this->search = '';
        $this->resetPage();
    }

    /** Ne garde que les critères connus, sous la forme attendue. */
    private function nettoyerCriteres($filters): array
    {
        if (! is_array($filters)) {
            return [];
        }

        $propres = [];

        foreach (['reference', 'delegue_nom', 'delegue_prenom', 'delegue_telephone'] as $cle) {
            if (isset($filters[$cle]) && is_scalar($filters[$cle]) && trim((string) $filters[$cle]) !== '') {
                $propres[$cle] = mb_substr(trim((string) $filters[$cle]), 0, self::SEARCH_MAX_LENGTH);
            }
        }

        if (isset($filters['type_achat']) && in_array($filters['type_achat'], self::TYPES_ACHAT, true)) {
            $propres['type_achat'] = $filters['type_achat'];
        }

        if (isset($filters['periode']) && is_array($filters['periode'])) {
            foreach (['start', 'end'] as $borne) {
                $date = $filters['periode'][$borne] ?? null;
                if (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && strtotime($date)) {
                    $propres['periode'][$borne] = $date;
                }
            }
        }

        return $propres;
    }

    protected function columns(): array
    {
        return [
            Column::make('Reférence', 'reference')
                ->format(fn ($value, $column, $row) => view('backend.purchase.reference', compact('row'))),
            Column::make('Date de paiement')
                ->format(fn ($value, $column, $row) => $row->created_at ? date('d-m-Y', strtotime($row->created_at)) : 'N/A'),
            Column::make('Quantité achetée (Kg)/ spéculation')
                ->format(fn ($value, $column, $row) => view('backend.purchase.quantity', compact('row')))
                ->addClass('text-center'),
            Column::make('Montant (FCFA)')
                ->format(fn ($value, $column, $row) => format_amount($row->purchaseItems->sum('amount'))),
            Column::make('Montant reglé en PUSH / ESPECES (FCFA)', 'amount_push')
                ->format(fn ($value, $column, $row) => view('backend.purchase.amount', compact('row'))),
            Column::make('Delegue ou pisteur')
                ->format(fn ($value, $column, $row) => $row->user ? $row->user->lastname.' '.$row->user->firstname : ''),
            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    if (! Gate::check('ACHAT DETAIL')) {
                        return null;
                    }

                    $nameTwo = 'Détail';
                    $linkTwo = route('backend.purchases.show', ['purchase' => $value]);

                    return view('backend.purchase.actions', compact('nameTwo', 'linkTwo', 'row'));
                }),
        ];
    }

    protected function query(): Builder
    {
        $query = Purchase::query()
            ->where('farmer_id', '=', $this->farmer->id)
            ->whereHas('year', fn ($q) => $q->where('state', '=', 1))
            ->select('purchases.*')
            ->with([
                'user:id,firstname,lastname,phone,email,username',
                'farmer:id,firstname,lastname,phone,identifier,residence,delegation',
                'year:id,name,speculation_id',
                'year.speculation:id,speculation_name',
                'purchaseItems:id,purchase_id,weight,amount,code',
            ]);

        $this->appliquerCriteres($query, $this->nettoyerCriteres($this->advancedFilters));

        return $query;
    }

    private function appliquerCriteres(Builder $query, array $criteres): void
    {
        $like = fn (string $valeur) => $this->like($valeur);

        if (isset($criteres['reference'])) {
            $query->where('purchases.reference', 'like', $like($criteres['reference']));
        }

        switch ($criteres['type_achat'] ?? 'TOUT') {
            case 'VENTE DIRECTE':
                $query->whereDoesntHave('depotventes');
                break;
            case 'DEPOT VENTE':
                $query->whereHas('depotventes');
                break;
            case 'PAIEMENT EN ATTENTE':
                $query->where('status', 'IMPAYE');
                break;
            case 'PAIEMENT EFFECTUÉ':
                $query->where('status', 'PAYE');
                break;
            case 'PAIEMENT NON EFFECTUÉ':
                $query->whereNull('status');
                break;
        }

        if (isset($criteres['periode']['start'])) {
            $query->whereDate('purchases.created_at', '>=', $criteres['periode']['start']);
        }
        if (isset($criteres['periode']['end'])) {
            $query->whereDate('purchases.created_at', '<=', $criteres['periode']['end']);
        }

        if (isset($criteres['delegue_nom'])) {
            $query->whereHas('user', fn ($q) => $q->where('users.lastname', 'like', $like($criteres['delegue_nom'])));
        }
        if (isset($criteres['delegue_prenom'])) {
            $query->whereHas('user', fn ($q) => $q->where('users.firstname', 'like', $like($criteres['delegue_prenom'])));
        }
        if (isset($criteres['delegue_telephone'])) {
            $telephone = preg_replace('/[^0-9]/', '', $criteres['delegue_telephone']);
            $query->whereHas('user', fn ($q) => $q->where('users.phone', 'like', $telephone.'%'));
        }
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
