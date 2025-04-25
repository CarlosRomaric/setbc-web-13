<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Year;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\DB;

class ExportYearDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $email;
    public $filename;
    public $userId;


    public function __construct($email, $filename, $userId)
    {
        $this->email = $email;
        $this->filename = $filename;
        $this->userId = $userId;
    }

    public function handle()
    {
        $user = User::findOrFail($this->userId);
        $data = [];

        // Pré-calcul des totaux pour éviter les requêtes répétées
        $quotaByYear = DB::table('quota_farmers')
            ->select('year_id', DB::raw('SUM(quota) as total_quota'))
            ->groupBy('year_id')
            ->pluck('total_quota', 'year_id');

        $purchasesByYear = DB::table('purchases')
            ->join('purchase_items', 'purchase_items.purchase_id', '=', 'purchases.id')
            ->select('purchases.year_id', DB::raw('SUM(purchase_items.weight) as total_weight'))
            ->groupBy('purchases.year_id')
            ->pluck('total_weight', 'purchases.year_id');

        Year::with('speculation')->chunk(100, function ($years) use (&$data, $quotaByYear, $purchasesByYear) {
            foreach ($years as $year) {
                $state = match ($year->state) {
                    1 => 'En cours',
                    3 => 'Clôturé',
                    default => "En attente d'activation"
                };

                $start = date('d-m-Y', strtotime($year->year_start_at));
                $end = date('d-m-Y', strtotime($year->year_end_at));

                $data[] = [
                    'Produit' => $year->speculation->speculation_name ?? '',
                    'Campagne' => "{$year->name} {$year->type} - {$state}",
                    'Période' => "Du {$start} - Au {$end}",
                    'Quantité attendue (KG)' => format_double($quotaByYear[$year->id] ?? 0),
                    'Quantité achetée (KG)' => format_double($purchasesByYear[$year->id] ?? 0),
                    'Prix bord champ' => $year->price,
                ];
            }
        });

        if (empty($data)) {
            $data[] = [
                'Produit' => '',
                'Campagne' => '',
                'Période' => '',
                'Quantité attendue (KG)' => '',
                'Quantité achetée (KG)' => '',
                'Prix bord champ' => ''
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([$this->email])
                ->subject('SETBC | Extraction en Excel Cooperative')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }
}
