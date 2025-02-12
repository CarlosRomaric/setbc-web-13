<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use App\Models\Purchase;
use App\Models\Depotvente;
use App\Models\Speculation;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Models\Delegation;

class PurchaseExportYearDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryPurchase;
    public $email;
    public $filename;
    public $year_id;
    public $user;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchase, $email, $filename)
    {
        $this->queryPurchase = $queryPurchase;
        $this->email = $email;
        $this->filename = $filename;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {
        $data = [];
        $year_id = $this->queryPurchase['year_id'];
        $purchase_type = $this->queryPurchase['purchase_type'];
    }
}
