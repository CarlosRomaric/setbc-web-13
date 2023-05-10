<?php

namespace App\Exports;

use App\Models\Sealed;
use Illuminate\Contracts\Support\Responsable;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;

class SealedsExport implements FromCollection, WithHeadings, Responsable
{
    private $lot_id;

    public function __construct($lot_id)
    {
        $this->lot_id = $lot_id;
    }

    public function collection()
    {
        return Sealed::select('code')
        ->where('lot_id', $this->lot_id)
        ->get();
    }

    public function headings(): array
    {
        return [
            'Code du scellé',
        ];
    }

    public function toResponse($request)
    {
        return response()->streamDownload(function () {
            $this->collection()->chunk(100, function ($records) {
                foreach ($records as $record) {
                    echo implode(',', $record->toArray()) . "\n";
                }
            });
        }, 'sealeds.xlsx');
    }
}
