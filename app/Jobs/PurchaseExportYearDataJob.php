<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PurchaseExportYearDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    
    public $queryPurchase;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchase, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPurchase = $queryPurchase;
        $this->email = $email;
        $this->filename = $filename;
        $this->startDate = $startDate;
        $this->endDate = $endDate;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        // Utiliser le service dédié pour l'export spécifique à une campagne
        $service = new \App\Services\YearPurchaseExportService();
        $service->generateExport(
            $this->queryPurchase,
            $this->email,
            $this->filename,
            $this->startDate,
            $this->endDate
        );
    }
}
