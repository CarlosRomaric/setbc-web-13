<?php


namespace App\Jobs;


use App\Mail\FarmerImportedMail;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class FarmerImportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $file;
    public $description;
    public $start;
    public $end;

    public $timeout = 1200;

    /**
     * FarmerImportJob constructor.
     * @param $file
     * @param $description
     */
    public function __construct($file, $description)
    {
        $this->file = $file;
        $this->description = $description;
        $this->start = Carbon::now()->format('d/m/Y H:i:s');
    }

    public function handle()
    {
        $this->store();

        $this->end = Carbon::now()->format('d/m/Y H:i:s');

        Mail::to('ekjd06@yahoo.fr')
            ->cc('diabate.ci@gmail.com')
            ->send(new FarmerImportedMail($this->description, $this->start, $this->end));
    }

    public function store()
    {
        $fileStream = fopen($this->file, 'r');

        $skipHeader = true;
        while (($line = fgetcsv($fileStream)) !== false) {
            if ($skipHeader) {
                // Skip the header
                $skipHeader = false;
                continue;
            }
            // For each line, we dispatch a job to process the line
            dispatch(new FarmerImportInsertingJob($line))->onQueue('importProcess');
        }

        // Close the file
        fclose($fileStream);

        // Deletes the file after processing
        unlink($this->file);
    }
}
