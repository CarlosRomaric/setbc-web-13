<?php

namespace App\Jobs\ExportExcel;

use App\Models\User;
use App\Models\Year;
use App\Models\Departement;
use App\Models\Speculation;
use App\Mail\ExcelExportMail;
use Illuminate\Bus\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Maatwebsite\Excel\Facades\Excel;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;

use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Contracts\Queue\ShouldBeUnique;


class DelegueExcelJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryDelegue;
    public $email;
    public $filename;
    public $userId;
    public $yearId;
    public $year;


    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($userId, $email, $filename, $yearId)
    {
        $this->userId = $userId;
        $this->email = $email;
        $this->filename = $filename;
        $this->userId = $userId;
        $this->yearId = $yearId;
    }

    /**
     * Execute the job.
     *
     * @return void
     */
    public function handle()
    {

        $delegue = $this->query()->get();

        if ($delegue->count() > 0) {
            foreach ($delegue as $row) {


                $data[] = [
                    'Matricule' => $row->reference,
                    'Nom & Prénoms' => $row->lastname . ' ' . $row->firstname,
                    'Contacts' => $row->phone,
                    'Coopérative' => $row->agribusiness->sigle,

                    'Qte achetée (Kg)' => $row->purchases()->where('year_id', $this->year->id)->get()->reduce(function ($total, $purchase) {
                        return $total + ($purchase->purchaseItems->reduce(function ($t, $item) {
                            return $t + $item->weight;
                        }, 0));
                    }, 0),

                ];
            }
        } else {


            $data[] = [
                'Matricule' => '',
                'Nom & Prénoms' => '',
                'Contacts' => '',
                'Coopérative' => '',
                'Qte achetée (Kg)' => '',

            ];
        }


        $filePath = Excel::raw(new ExportExcel($data), \Maatwebsite\Excel\Excel::XLSX);

        Mail::send([], [], function ($message) use ($filePath) {
            $message->to([
                $this->email
            ])->subject('SETBC | Extraction en excel')
                ->attachData($filePath, $this->filename . '.xlsx', [
                    'mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                ]);
        });
    }


    public function query(): Builder
    {

        Log::info('test');
        $user = User::find($this->userId);
        Log::info($this->userId);

        $this->year = (session()->get('year_id') === 0 || is_null(session()->get('year_id'))) ? Year::where([['state', 1], ['speculation_id', Speculation::where('speculation_name', 'Cacao')->first()->id]])->first() : Year::find(session()->get('year_id'));

        if ($user->type == "CONSEIL" || $user->type == "AUTRES") {

            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->where(function ($query) {
                    $query->where('reference', 'not like', 'PA%')
                        ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
                })
                ->with('agribusiness')
                ->orderByDesc('created_at');
        }
        if ($user->type == "DELEGATION") {

            $delegation = $user->delegation->identifier;

            $departements = Departement::where('delegation_id', $delegation)->pluck('name');
            $delegues = User::query()
                ->where('type', '=', 'DELEGUE')
                ->where(function ($query) {
                    $query->where('reference', 'not like', 'PA%')
                        ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
                })
                ->with('agribusiness')
                ->whereIn('departement', $departements)
                ->orderByDesc('created_at');

            return $delegues;
        }

        if ($user->type == "COOPERATIVE" || $user->type == "COOPERATIVE-SUPERVISEUR") {
            return User::query()
                ->where('type', '=', 'DELEGUE')
                ->where(function ($query) {
                    $query->where('reference', 'not like', 'PA%')
                        ->orWhereNull('reference'); // Inclut aussi les cas où reference est null
                })
                ->with('agribusiness')
                ->where('agribusiness_id', '=', $user->agribusiness_id)
                ->orderByDesc('created_at');;
        }
    }
}
