<?php

namespace App\Http\Livewire\Backup;

use App\Models\Backup;
use Illuminate\Database\Eloquent\Builder;
use Jantinnerezo\LivewireAlert\LivewireAlert;
use Rappasoft\LaravelLivewireTables\DataTableComponent;
use Rappasoft\LaravelLivewireTables\Views\Column;
use Rappasoft\LaravelLivewireTables\Views\Filter;

class BackupTable extends DataTableComponent
{
    use LivewireAlert;

    protected $listeners = ['refreshList' => 'query'];

    public array $sortNames = [
        'created_at'    => 'Date',
        'label'         => 'Environnement',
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
            'label'         => Filter::make('Environnement')->select([
                ''           => 'Tous',
                'Production' => 'Production',
                'Recette'    => 'Recette',
                'Test'       => 'Test',
            ]),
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

            Column::make('Environnement', 'label')
                ->format(function ($value) {
                    $color = match ($value) {
                        'Production' => 'bg-green-100 text-green-800 border-green-200',
                        'Recette'    => 'bg-blue-100 text-blue-800 border-blue-200',
                        'Test'       => 'bg-yellow-100 text-yellow-800 border-yellow-200',
                        default      => 'bg-gray-100 text-gray-800 border-gray-200',
                    };

                    $data = '<span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold border ' . $color . '">' . e($value) . '</span>';

                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),

            Column::make('Fichier', 'filename')
                ->format(function ($value, $column, $row) {
                    $size = $row->human_size ?? '—';
                    $data = '<div class="flex flex-col items-start">'
                        . '<span class="font-medium text-gray-800"><i class="fa fa-file-code-o mr-1 text-gray-500"></i>' . e($value) . '</span>'
                        . '<span class="text-xs text-gray-500 mt-0.5">' . e($size) . '</span>'
                        . '</div>';

                    return view('backend.actions.html', compact('data'));
                })
                ->sortable(),

            Column::make('N° série', 'device_serial')
                ->format(function ($value) {
                    $data = '<span class="font-mono text-xs text-gray-700 bg-gray-100 px-2 py-1 rounded">' . e($value) . '</span>';

                    return view('backend.actions.html', compact('data'));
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
                    return $row->agribusiness->sigle ?? '—';
                }),

            Column::make('Actions', 'id')
                ->format(function ($value, $column, $row) {
                    return view('backend.backup.actions', ['row' => $row]);
                }),
        ];
    }

    public function query(): Builder
    {
        return Backup::query()
            ->with(['user', 'agribusiness', 'delegation'])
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
            ->when($this->getFilter('label'), function ($query, $label) {
                $query->where('label', $label);
            })
            ->when($this->getFilter('device_serial'), function ($query, $serial) {
                $query->where('device_serial', $serial);
            })
            ->orderByDesc('created_at');
    }
}
