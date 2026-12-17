<?php

namespace App\Http\Livewire\Year;

use App\Http\Livewire\ExportExcel\ExportExcel;
use App\Models\PaiementFailed;
use App\Tables\BaseTable;
use App\Tables\Column;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Paiements en attente (IMPAYE) de la coopérative, page d'une campagne.
 *
 * Corrigé en reprenant la table :
 *  - la recherche (orWhere hors groupe) montrait les paiements des autres
 *    coopératives, et des paiements déjà réglés ;
 *  - destroySelected() supprimait les paiements cochés sans droit : retirée.
 * Inchangé : la campagne ($year) n'a jamais filtré la liste.
 */
class PaiementFailedTable extends BaseTable
{
    use LivewireAlert;

    public $year;
    public $selectedPayementMethod = 'tout';

    protected array $locked = ['year'];

    protected $listeners = [
        'refreshList' => '$refresh',
        'getStatus',
    ];

    protected function bulkActions(): array
    {
        return [
            'exportSelected' => 'Exporter en EXCEL',
        ];
    }

    public function exportSelected()
    {
        return Excel::download(new ExportExcel($this->getDataForExport()), 'document-paiement-attente'.date('d-m-Y-H-m').'.xlsx');
    }

    public function getDataForExport()
    {
        $data = [];

        foreach ($this->builder()->get() as $row) {
            if (isset($row->sender)) {
                $numero = substr($row->sender, 0, 3).' '.implode(' ', str_split(substr($row->sender, 3), 2));
            } else {
                $numero = implode(' ', str_split((string) $row->phone, 2));
            }

            $data[] = [
                'Date' => optional($row->created_at)->format('d/m/Y H:i:s'),
                'Reference' => $row->reference,
                'Mode de paiement' => $row->type.' '.($row->status == 'IMPAYE' ? 'EN COURS' : 'PAYE'),
                'Expéditeur' => $numero,
                'Destinataire' => $numero,
                'Montant (XOF)' => format_amount($row->amount),
            ];
        }

        return $data;
    }

    public function getStatus($value)
    {
        $this->selectedPayementMethod = is_string($value) ? $value : 'tout';
    }

    protected function columns(): array
    {
        $colonnes = [
            Column::make('Date')
                ->format(fn ($value, $column, $row) => format_date_two_lines($row->created_at)),
            Column::make('Reference', 'reference'),
            Column::make('Mode de paiement', 'type')
                ->format(fn ($value, $column, $row) => view('backend.paiement-failed.payment-type', compact('row'))),
            Column::make('Délégué/Contact', 'sender')
                ->format(fn ($value, $column, $row) => format_person_contact($row->user, 'text-red-500', $row->sender)),
            Column::make('Producteur/Contact', 'receiver')
                ->format(fn ($value, $column, $row) => format_person_contact($row->farmer, 'text-gray-600', $row->receiver)),
            Column::make('Montant (FCFA)')
                ->format(fn ($value, $column, $row) => format_amount($row->amount)),
        ];

        if (auth()->user()->type == 'AUTRES') {
            $colonnes[] = Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    $nameOne = 'Raison';

                    return view('backend.paiement-failed.actions', compact('nameOne', 'row'));
                });
        }

        return $colonnes;
    }

    protected function applySearch(Builder $query, string $like): void
    {
        $query->where(fn (Builder $group) => $group
            ->where('reference', 'like', $like)
            ->orWhereHas('user', fn (Builder $q) => $q->where('firstname', 'like', $like)->orWhere('lastname', 'like', $like))
            ->orWhere('sender', 'like', $like)
            ->orWhere('receiver', 'like', $like)
            ->orWhere('amount', 'like', $like));
    }

    protected function query(): Builder
    {
        $user = auth()->user();

        $query = PaiementFailed::query()
            ->where('status', 'IMPAYE')
            ->with('purchase.user', 'user', 'farmer')
            ->whereHas('purchase.user', fn (Builder $q) => $q->where('agribusiness_id', '=', $user->agribusiness_id))
            ->fromAgribusinessAndBuyer();

        if ($this->selectedPayementMethod === 'en ligne') {
            $query->where('type', 'ONLINE');
        } elseif ($this->selectedPayementMethod !== 'tout') {
            $query->where('type', 'OFFLINE');
        }

        return $query;
    }

    protected function defaultSort(Builder $query): void
    {
        $query->orderByDesc('created_at');
    }
}
