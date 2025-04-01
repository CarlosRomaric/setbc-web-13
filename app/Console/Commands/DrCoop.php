<?php

namespace App\Console\Commands;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Departement;
use App\Models\User;
use Mail;
use Illuminate\Console\Command;

class DrCoop extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'dr:coop';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Extracts stats of Dr. COOP';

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

        $csvFilePath = storage_path('dr_cooperatives.csv');

        $file = fopen($csvFilePath, 'w');

        fputcsv($file, [
            'dr',
            'nombre_cooperative',
            'nombre_delegue',
            'nombre_magasins',
            'nombre_magasiniere',
            'nombre_adg',
            'total_user',
        ]);

        $result = [];

        $data = [
            'dr' => '',
            'nombre_cooperative' => '',
            'nombre_delegue' => '',
            'nombre_magasins' => '',
            'nombre_magasiniere' => '',
            'nombre_adg' => '',
            'total_user' => '',
        ];

        $dr = Delegation::all();

        $bar = $this->output->createProgressBar($dr->count());
        $bar->start();

        foreach ($dr as $d) {

            $cooperative = 0;
            $delegue = 0;
            $magasin = 0;
            $magasiniere = 0;
            $adg = 0;
            $total_user = 0;

            $agribusinesses = Agribusiness::where('delegation_id', $d->id)->get();
            foreach ($agribusinesses as $agribusiness) {
                $cooperative += User::where('agribusiness_id', $agribusiness->id)->whereIN('type', ['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR'])->count();
                $delegue += User::where('agribusiness_id', $agribusiness->id)->where('type', 'DELEGUE')->count();
                $magasin += User::where('agribusiness_id', $agribusiness->id)->where('type', 'MAGASINIER')->count();
                $magasiniere += $agribusiness->storages()->count();
                $adg += User::where('agribusiness_id', $agribusiness->id)->where('type', 'ADG')->count();
                $total_user += User::where('agribusiness_id', $agribusiness->id)->count();
            }


            $data['dr'] = $d->delegation_name;
            $data['nombre_cooperative'] = $cooperative;
            $data['nombre_delegue'] = $delegue;
            $data['nombre_magasins'] = $magasin;
            $data['nombre_magasiniere'] = $magasiniere;
            $data['nombre_adg'] = $adg;
            $data['total_user'] = $total_user;

            // Write the data row to the CSV file
            fputcsv($file, $data);

            // Advance the progress bar
            $bar->advance();

        }

        $bar->finish();

        $this->info("\n DR Cooperative data has been exported to " . $csvFilePath);

        Mail::send([], [], function ($message) use ($csvFilePath) {
            $message->to([
                'i.fleifel@panelys.com',
                'e.botcheme@panelys.com'
            ])->subject('SETBC | Rapport DR - Cooperative')
                ->attach($csvFilePath);
        });



        return 0;
    }
}