<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\Reclamation;
use Illuminate\Bus\Queueable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Support\Facades\Mail;

class ReclamationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;
    public $userId;
    public $user;
    public $queryReclamation;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryReclamation, $email, $filename, $startDate = null, $endDate = null)
    {
        $this->queryReclamation = $queryReclamation;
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
        $userId = $this->queryReclamation['userId'];
        $user = User::find($userId);

        $reclamationIds = collect($this->queryReclamation['ids']);
        
        if($user->type =="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG")
        {
            $query = Reclamation::with('agribusiness')->whereIn('id', $reclamationIds)
                ->where('agribusiness_id', '=', $user->agribusiness_id);
        }else{
            $query = Reclamation::with('agribusiness')->whereIn('id', $reclamationIds);
        }

        // Appliquer les filtres de date si présents
        $startDate = $this->startDate;
        $endDate = $this->endDate;
        
        if ($startDate && $endDate) {
            $query->whereBetween('created_at', [$startDate, $endDate]);
        } elseif ($startDate) {
            $query->where('created_at', '>=', $startDate);
        } elseif ($endDate) {
            $query->where('created_at', '<=', $endDate);
        }

        $data = [];
        $hasData = false;
        
        $query->lazy()->each(function ($row) use (&$data, &$hasData) {
            $hasData = true;
            $data[] = [
                'Reference'=>$row->reference,
                'Canal'=>$row->canal,
                'initiateur'=> $row->initiator,
                'Contact'=>$row->phone,
                'Email'=>$row->email,
                'Coopérative'=>optional($row->agribusiness)->name ?? 'N/A',
                'Type de réclamation'=>$row->reclamation_type,
                'Date de la réclamation'=>date('d-m-Y', strtotime($row->created_at)),
                'Heure de la réclamation'=>date('H:i:s', strtotime($row->created_at)),
                'Statut'=>$row->status,
            ];
        });
        
        if (!$hasData) {
            $data[] = [
                'Reference'=>'',
                'Canal'=>'',
                'initiateur'=> '',
                'Contact'=>'',
                'Email'=>'',
                'Coopérative'=>'',
                'Type de réclamation'=>'',
                'Date de la réclamation'=>'',
                'Heure de la réclamation'=>'',
                'Statut'=>'',
            ];
        }

        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                    $this->email
            ])->subject('SETBC | Extraction en excel Cooperative')
            ->attachData($filePath, $this->filename .'.xlsx', [
                'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ]);
        });
       
    }


    public function query($queryReclamation)
    {
        $userId = $queryReclamation['userId'];
        $user = User::find($userId);

        $reclamationIds = collect($queryReclamation['ids']);
        
        if($user->type =="COOPERATIVE" || $user->type=="COOPERATIVE-SUPERVISEUR" || $user->type=="ADG")
        {
            $query = Reclamation::whereIn('id', $reclamationIds)
                ->where('agribusiness_id', '=', $user->agribusiness_id);
        }else{
            $query = Reclamation::whereIn('id', $reclamationIds);
        }

        // Appliquer les filtres de date si présents
        $startDate = $queryReclamation['start_date'] ?? null;
        $endDate = $queryReclamation['end_date'] ?? null;
        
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
