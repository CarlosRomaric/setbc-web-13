<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Chargement;
class UpdateEndChargement extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'chargement:end';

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
        $chargements = Chargement::where('status','Terminé')->get();
        foreach ($chargements as $chargement) {
            $chargement->end_chargement= $chargement->updated_at;
            $chargement->save();

        }
        return 0;
    }
}
