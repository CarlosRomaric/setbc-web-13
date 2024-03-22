<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use Mail;

class NotifyPOSRechargePhoneNumber extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'coop:recharge';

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
        $users = User::whereIn('type',['cooperative','COOPERATIVE-SUPERVISEUR'])->get();
        foreach($users as $user)
        {
            $agribusiness = $user->agribusiness;
            $recharge_number = $user->username_panelys;
            if (substr($recharge_number, 0, 3) === '225') {
                $recharge_number = substr($recharge_number, 3); // Remove the first 3 characters
            }


            $data = [
                "agribusiness"=>$agribusiness,
                "recharge_number"=>$recharge_number
            ];

            Mail::send('emails.others.rechargenumberreminder', $data, function($message) use($user) {
                $message->to([
                    'i.fleifel@panelys.com',
                ], $user->lastname.' '.$user->firstname)->subject("Rappel : Recharge de compte via Push POS");
            });
            dd('inn');
        }
        return 0;
    }
}
