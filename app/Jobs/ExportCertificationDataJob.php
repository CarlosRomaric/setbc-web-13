<?php

namespace App\Jobs;

use App\Models\Certification;
use Illuminate\Bus\Queueable;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Maatwebsite\Excel\Facades\Excel;
use App\Http\Livewire\ExportExcel\ExportExcel;
use Illuminate\Support\Facades\Mail;

class ExportCertificationDataJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $queryCertification;
    public $email;
    public $filename;
    /**
     * Create a new job instance.
     *
     * @return void
     */
    public function __construct($queryCertification, $email, $filename)
    {
        $this->queryCertification = $queryCertification;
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
       
        
        $certificationIds = collect($this->queryCertification)->pluck('id');
        $certifications = Certification::whereIn('id',$certificationIds)->get();

        if($certifications->count() > 0){
            foreach ($certifications as $row) {
                $data[]=[
                    'Nom'=>$row->name,
                    'Code'=>$row->code,
                    'Spéculation'=>$row->speculation ? $row->speculation->speculation_name : "",
                ];
            }
        }else{
                $data[]=[
                    'Nom'=>'',
                    'Code'=>'',
                    'Spéculation'=>'',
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
}
