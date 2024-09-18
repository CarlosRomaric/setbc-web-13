<?php

namespace App\Http\Livewire\ExportExcel;

use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;


class ExportExcelQuery implements FromQuery, WithHeadings, WithStyles
{
    public $query;
    public $headers;

    public function __construct($query, $headers)
    {
        $this->query = $query;
        $this->headers = $headers;
    }

    public function query()
    {
        return $this->query;
    }


    public function headings(): array
    {
        return $this->headers;
    }

    public function chunkSize(): int
    {
        return 1000; // Taille des chunks
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = $this->query->count() + 1; // +1 pour la ligne d'en-tête

        // Appliquer le centrage vertical et horizontal et le "wrap text" à toutes les cellules
        $sheet->getStyle("A1:D$lastRow")->applyFromArray([
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
            'wrapText' => true,
        ]);

        // Mettre en gras la première ligne (en-têtes)
        $sheet->getStyle('1')->getFont()->setBold(true);
    }

}
