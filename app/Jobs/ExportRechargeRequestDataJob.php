<?php

namespace App\Jobs;

use Illuminate\Bus\Queueable;
use App\Models\RechargeRequest;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ExportRechargeRequestDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryRechargeRequest;
    public $email;
    public $filename;
    public $startDate;
    public $endDate;

    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryRechargeRequest, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryRechargeRequest = $queryRechargeRequest;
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
        $rechargeRequestIds = collect($this->queryRechargeRequest['ids']);

        $query = RechargeRequest::query()->whereIn('id', $rechargeRequestIds);

        if ($this->startDate && $this->endDate) {
            $query = $query->whereBetween('created_at', [$this->startDate, $this->endDate]);
        } elseif ($this->startDate) {
            $query = $query->where('created_at', '>=', $this->startDate);
        } elseif ($this->endDate) {
            $query = $query->where('created_at', '<=', $this->endDate);
        }

        $data = [];
        $hasData = false;

        $query->with('user')->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $date = date('d-m-Y', strtotime($row->created_at));
            $heure =  date('H:i:s', strtotime($row->created_at));

            $data[]=[
                'Delegue/Pisteur'=>$row->user->firstname.' '.$row->user->lastname,
                'montant'=> format_amount($row->amount).' FCFA',
                'Date de la demande'=> $date,
                'Heure de la demande'=> $heure,
            ];
        });

        if (!$hasData) {
            $data[]=[
                'Delegue/Pisteur'=>'',
                'montant'=>'',
                'Date de la demande'=>'',
                'Heure de la demande'=>'',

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
}
