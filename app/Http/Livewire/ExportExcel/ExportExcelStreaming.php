<?php

namespace App\Http\Livewire\ExportExcel;


use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithHeadings;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Maatwebsite\Excel\Concerns\FromQuery;


class ExportExcelStreaming implements FromQuery, WithHeadings,  WithChunkReading, WithStyles, ShouldAutoSize
{
    use Exportable;

    public $data;
    public $header;
    public $row;

    public function __construct($data, $header, $rowFar)
    {

        $this->data = $data;
        $this->header = $header;
        $this->row = $row;
    }

    public function query()
    {
        return $this->data;
    }



    public function chunkSize(): int
    {
        return 1000; // Taille des chunks
    }


    public function headings(): array
    {
        $header = [];
        
        foreach ($this->data[0] as $key => $value) {
          $header[]= $key;
        }
       
        // Remplacez les valeurs par les en-têtes correspondants à vos colonnes
        return $header;
    }

    public function styles(Worksheet $sheet)
    {
        $lastRow = $sheet->getHighestRow();

        // Appliquer le centrage vertical et horizontal et le "wrap text" à toutes les cellules
        $sheet->getStyle("A1:F$lastRow")->applyFromArray([
            'alignment' => [
                'vertical' => Alignment::VERTICAL_CENTER,
                //'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
            'wrapText' => true,
        ]);
        
        // Mettre en gras la première ligne (en-têtes)
        $sheet->getStyle('1')->getFont()->setBold(true);
    }


}
