<?php


namespace App\Excel;


use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithChunkReading;

class FarmerImport implements ToCollection, WithChunkReading, ShouldQueue
{

    public function chunkSize(): int
    {
        return 1000;
    }

    public function collection(Collection $collection)
    {

    }
}
