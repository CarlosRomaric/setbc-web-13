<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\PurchaseContentious;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportPurchaseContentiouseDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryPurchaseContentiouse;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryPurchaseContentiouse, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryPurchaseContentiouse = $queryPurchaseContentiouse;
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
        $purchaseContentiousIds = collect($this->queryPurchaseContentiouse['ids']);
        
        $query = PurchaseContentious::with('user')->whereIn('id', $purchaseContentiousIds)->latest('created_at');

        if ($this->startDate && $this->endDate) {
            $query = $query->whereBetween('created_at', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query = $query->where('created_at', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query = $query->where('created_at', '<=', $this->endDate);
        }

        $data = [];
        $hasData = false;
        
        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $data[] = [
                'Scellé' => $row->code,
                'Date d\'achat' => date('d-m-Y', strtotime($row->created_at)),
                'Heure d\'achat' => date('H:i:s', strtotime($row->created_at)),
                'Délégué' => $row->user->lastname . ' ' . $row->user->firstname,
            ];
        });
        
        if (!$hasData) {
            $data[] = [
                'Scellé' => '',
                'Date d\'achat' => '',
                'Heure d\'achat' => '',
                'Délégué' => '',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SETBC | Extraction en excel')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
    }

    public function query($queryPurchaseContentiouse)
    {
        $userId = $queryPurchaseContentiouse['userId'];
        $user = User::find($userId);

        $query = PurchaseContentious::with('user');

        if ($user->isAdmin() || $user->isDeveloper() || $user->isPanelysAgent()) {
            $query = $query->latest('created_at');
        } else {
            $query = $query
                ->latest('created_at')
                ->whereHas('user', function ($subquery) use ($user) {
                    $subquery->where('agribusiness_id', '=', $user->agribusiness_id);
                });
        }

        // Appliquer les filtres de date si présents
        $startDate = $queryPurchaseContentiouse['start_date'] ?? null;
        $endDate = $queryPurchaseContentiouse['end_date'] ?? null;
        
        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->where('created_at', '>=', $startDate);
        } elseif ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        return $query;
    }
}