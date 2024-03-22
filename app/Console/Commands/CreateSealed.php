<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Carbon\Carbon;
use App\Models\Departement;
use App\Models\SealedBadge;
use App\Models\Sealed;
use App\Models\Lot;
use App\Models\User;
use Log;

class CreateSealed extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sealed:create';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Create Sealeds';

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
        $dr = 'DUEKOUE';
        $nombre = 677000;
        $start="08232400";
        $end  ="08232400";
        $lot = new Lot();
        $departement = Departement::where('name',$dr)->get()->first();
        $departement_code = sprintf('%02d',$departement->code_ccc);
        $user = User::whereUsername('yeo')->get()->first();
        $user_id = $user->id;
	
        $count = Sealed::where('code','like',substr($departement->code_ccc, 0, 2).'%')->count()+1;
        $current_year = date('y');
        $current_month = date('m');
        $lot->num = 'CCC-'.$departement_code.'-'.$current_year.'-'.sprintf('%04d',Lot::all()->count() + 1);
        $lot->type = 'BARCODE' ;
        $lot->save();
        $lot_id = $lot->id;
	$this->info($nombre);
        for ($i=667001; $i <= $nombre ; $i++) { 

		$this->info($i);
        	if ($i % 101 == 0 || $i == 667001) {
            	$sealed_badge = new SealedBadge;
                $sealed_badge->created_at = Carbon::parse(Carbon::now())->format('Y-m-d H:i:s');
                $sealed_badge->updated_at = Carbon::parse(Carbon::now())->format('Y-m-d H:i:s');
            	$sealed_badge->save();
	            $sealed_badge_id = $sealed_badge->id;
            }

            $sealed = new Sealed;
            $paddedNumber = str_pad($i, 6, "0", STR_PAD_LEFT);
            $sealed->code = $start.$paddedNumber;
            $sealed->sealed_badge_id = $sealed_badge_id;
            $sealed->statut = 'NO USED';
            $sealed->lot_id = $lot_id;
            $sealed->save();
	    Log::info($sealed->code);

        }


        return 0;
    }
}
