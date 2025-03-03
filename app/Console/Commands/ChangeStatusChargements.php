<?php

namespace App\Console\Commands;

use App\Models\Chargement;
use Illuminate\Console\Command;

class ChangeStatusChargements extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:statut';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Change le statut des chargements après 3min d\'inactivité';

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
        $chargements = Chargement::where('status', 'Démarrer')
            ->whereHas('chargementItems', function ($query) {
               $query->where('created_at', '<=' , now()->subMinutes(3));
            })
            ->get();
           
            //dd($chargements->toArray());

            foreach($chargements as $chargement){
                $chargement->status = "En pause";
                $chargement->save();
            }

            $this->info('La mise à jour des chargements ont été éffectués');
    }
}
