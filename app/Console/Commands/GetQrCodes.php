<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class GetQrCodes extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'purchase:qr';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $sealeds = file_get_contents(storage_path('purchase.json'));
        $sealeds = json_decode($sealeds);
        $sealeds = array_slice($sealeds,0,500);
        $data = [
            'sealeds'=>$sealeds,
            'departement'=>(object)[
                'name'=>'DIVO'
            ],
            'lot'=>(object)[
                'num'=>'0001',
                'user'=>(object)[
                    'firstname'=>'bob'
                ],
                'created_at'=>'toTday'
            ]
        ];
        $type='bar';

        $file = 'qr_code_test.pdf';

        $pdf = \PDF::loadView($type == 'QR CODE' ? 'backend.lot.print' : 'backend.lot.print-bar',[
            "sealeds" => $data["sealeds"],
           "lot" => $data["lot"],
           "departement" => $data["departement"]
       ])->setPaper('a4', 'portrait');
        $pdf->save(public_path($file));

        return 0;
    }
}
