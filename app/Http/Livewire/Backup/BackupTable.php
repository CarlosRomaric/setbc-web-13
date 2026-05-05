<?php

namespace App\Http\Livewire\Backup;

use App\Models\Backup;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

class BackupTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = [
        'refreshList'  => 'query',
        'deleteBackup' => 'deleteBackup',
    ];

    public array $sortNames = [
        'created_at'    => 'Date',
        'filename'      => 'Fichier',
        'device_serial' => 'N° série',
    ];

    protected string $tableName = 'backups';

    public function filters(): array
    {
        $serials = Backup::query()
            ->whereNotNull('device_serial')
            ->distinct()
            ->orderBy('device_serial')
            ->pluck('device_serial')
            ->mapWithKeys(fn ($s) => [$s => $s])
            ->toArray();

        return [
            'start_date'    => Filter::make('Date de début')->date([]),
            'end_date'      => Filter::make('Date de fin')->date([]),
            'device_serial' => Filter::make('N° série du terminal')->select(
                array_merge(['' => 'Tous les terminaux'], $serials)
            ),
        ];
    }

    public function columns(): array
    {
        return [
            Column::make('Date', 'created_at')
                ->format(function ($value) {
                    return optional($value)->format('d/m/Y H:i');
                })
                ->sortable(),

            Column::make('Délégué')
                ->format(function ($value, $column, $row) {
                    if (!$row->user) {
                        return '—';
                    }

                    $name = trim(($row->user->lastname ?? '') . ' ' . ($row->user->firstname ?? ''));
                    $name = $name !== '' ? $name : ($row->user->name ?? '—');
                    $data = '<span class="text-gray-800">' . e($name) . '</span>';

                    return view('backend.actions.html', compact('data'));
                }),

            Column::make('Coopérative')
                ->format(function ($value, $column, $row) {
                    if (!$row->agribusiness) {
                        return '—';
                    }

                    $sigle     = $row->agribusiness->sigle ?? '—';
                    $reference = $row->agribusiness->reference;

                    $data = '<div class="flex flex-col items-start">'
                        . '<span class="font-medium text-gray-800">' . e($sigle) . '</span>'
                        . ($reference ? '<span class="text-xs text-gray-500 mt-0.5">' . e($reference) . '</span>' : '')
                        . '</div>';

                    return view('backend.actions.html', compact('data'));
                }),

            Column::make('Délégation régionale')
                ->format(function ($value, $column, $row) {
                    $delegationName = optional(optional($row->agribusiness)->delegation)->delegation_name;

                    return $delegationName ?: '—';
                }),

            Column::make('Fichier', 'filename')
                ->format(function ($value, $column, $row) {
                    $size = $row->human_size ?? '—';
                    $data = '<div class="flex flex-col items-start">'
                        . '<span class="font-medium text-gray-800"><i class="mr-1 text-gray-500 fa fa-file-code-o"></i>' . e($value) . '</span>'
                        . '<span class="text-xs text-gray-500 mt-0.5">' . e($size) . '</span>'
                        . '</div>';

                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),

            Column::make('N° série', 'device_serial')
                ->format(function ($value) {
                    $data = '<span class="px-2 py-1 font-mono text-xs text-gray-700 bg-gray-100 rounded">' . e($value) . '</span>';

                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),



            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.backup.actions', ['row' => $row]);
                }),
        ];
    }

    public function deleteBackup(string $id): void
    {
        if (!auth()->user()->can('BACKUP SUPPRESSION')) {
            $this->alert('error', "Vous n'avez pas la permission de supprimer une sauvegarde.", [
                'position' => 'top-end',
                'timer'    => 3000,
                'toast'    => true,
                'width'    => '400',
            ]);

            return;
        }

        $backup = Backup::find($id);

        if (!$backup) {
            $this->alert('error', 'Sauvegarde introuvable.', [
                'position' => 'top-end',
                'timer'    => 3000,
                'toast'    => true,
                'width'    => '400',
            ]);

            return;
        }

        if (Storage::disk('backups')->exists($backup->file_path)) {
            Storage::disk('backups')->delete($backup->file_path);
        }

        $backup->delete();

        $this->alert('success', 'Sauvegarde supprimée avec succès.', [
            'position' => 'top-end',
            'timer'    => 3000,
            'toast'    => true,
            'width'    => '400',
        ]);

        $this->emitSelf('refreshList');
    }

    public function query(): Builder
    {
        return Backup::query()
            ->with(['user', 'agribusiness.delegation', 'delegation'])
            ->when($this->getFilter('search'), function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('device_serial', 'like', '%' . $search . '%')
                        ->orWhere('label', 'like', '%' . $search . '%')
                        ->orWhere('filename', 'like', '%' . $search . '%')
                        ->orWhereHas('user', function ($u) use ($search) {
                            $u->where('lastname', 'like', '%' . $search . '%')
                                ->orWhere('firstname', 'like', '%' . $search . '%')
                                ->orWhere('reference', 'like', '%' . $search . '%');
                        })
                        ->orWhereHas('agribusiness', function ($a) use ($search) {
                            $a->where('sigle', 'like', '%' . $search . '%');
                        });
                });
            })
            ->when($this->getFilter('start_date'), function ($query, $startDate) {
                $query->whereDate('created_at', '>=', $startDate);
            })
            ->when($this->getFilter('end_date'), function ($query, $endDate) {
                $query->whereDate('created_at', '<=', $endDate);
            })
            ->when($this->getFilter('device_serial'), function ($query, $serial) {
                $query->where('device_serial', $serial);
            })
            ->orderByDesc('created_at');
    }
}
