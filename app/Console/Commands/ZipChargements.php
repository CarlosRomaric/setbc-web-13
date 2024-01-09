<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Agribusiness;
use App\Models\User;
use App\Models\Sealeds;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Actions\CreateZipFileFromQuery;

class ZipChargements extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'zip:chargements {--coop= : Specify the reference.}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'zip chargement items';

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
        $purchase_items = [];
        $agribusiness = Agribusiness::where('reference',$this->option('coop'))->get()->first();
        if(!is_null($agribusiness))
        {
            $users = User::where('agribusiness_id',$agribusiness->id)->where('type','MAGASINIER')->get()->pluck('id');
            $chargement_items = ChargementItem::whereIn('user_id',$users)->get();

            (new CreateZipFileFromQuery())->run($chargement_items, $agribusiness->reference, "zip-files/chargements");
            $this->info($agribusiness->name . " Chargement Zipped File was created Successfully");   
        }else{
            $this->error("Agribusiness is not found!");
        }
        return 0;
    }
}
