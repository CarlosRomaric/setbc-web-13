<?php 

namespace App\Http\Livewire\ExportExcel;

use Maatwebsite\Excel\Concerns\FromCollection;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;

class ExportExcel implements FromCollection, WithHeadings, WithStyles
{
    public $data;
   
    public function __construct($data){
        
        $this->data = $data;
       
    }

    public function collection()
    {
        
        return collect($this->data);
    }

    public function headings(): array
    {
       // dd($this->data);

        $header = [];
        
        foreach ($this->data[0] as $key => $value) {
          $header[]= $key;
        }

         //dd($header);
        // Remplacez les valeurs par les en-têtes correspondants à vos colonnes
        return $header;
    }

    public function chunkSize(): int
    {
        return 1000; // Taille des chunks
    }

    public function styles(Worksheet $sheet)
    {
        // return [
        //     // L'index 1 correspond à la première ligne (les en-têtes) dans Excel
        //     1 => ['font' => ['bold' => true]],
        // ];
        
        $lastRow = count($this->data) + 1; // +1 for the header row
        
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