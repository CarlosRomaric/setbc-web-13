<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Mail;
use App\Models\Agribusiness;
use App\Models\User;

class ResendCooperativeEmail extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'cooperatives:email';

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

        $agribusinesses = Agribusiness::whereIn('reference',["SC130013","SC040073","SC010039","SC010217","SC010068","SC010099","SC020223","SC020134","SC020178","SC020086","SC090084","SC020019","SC040028","SC090012","SC080998","SC081235","SC080872","SC08028","SC030028"])->get();
        foreach($agribusinesses as $agribusiness)
        {
            $user = User::where('agribusiness_id',$agribusiness->id)->where('type','COOPERATIVE')->get()->first();
            $data = [];
            $data['phone_pca']=$user->username_panelys;
            $data['user']=$user;
            $data['password']=$user->username;
            Mail::send('backend.user.mail', $data, function($message) use($user) {
    			$message->to([
					$user->email,
					'i.fleifel@panelys.com',
					'e.botcheme@panelys.com',
					//'c.nguetta@panelys.com',
					//'ekjd06@yahoo.fr',
					//'agbozia@panelys.com',
					//'a.nadou@panelys.com'
				], $user->lastname.' '.$user->firstname)->subject('Création de compte admin coopérative');
			});
        }

        return 0;
    }
}

