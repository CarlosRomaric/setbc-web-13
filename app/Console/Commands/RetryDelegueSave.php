<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\DelegueSave;
use App\Models\User;
use App\Models\Agribusiness;
class RetryDelegueSave extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'delegue:save {--phone= : Specify the phone.}';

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

	$token = $this->token();
        $delegue = DelegueSave::where('phone',$this->option('phone'))->get()->first();
        $user = User::where('username','panelys')->get()->first();
        $token = $user->token();
	dd($delegue->agribusiness_id);
        $agribusiness = Agribusiness::where('id',$delegue->agribusiness_id)->get()->first();

        DelegueSave::post($token,$delegue,$agribusiness->pos_id);

        return 0;
    }

    public function token()
    {
       $username = config('panelys-push.username');
       $password = config('panelys-push.password');

    	if ($username == '' || $password == '')
        	return false;

        $url = config('panelys-push.host')."/api/users/signin";

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_URL, $url);
        curl_setopt($curl, CURLOPT_POST, true);
        curl_setopt($curl, CURLOPT_RETURNTRANSFER, true);

        $headers = array(
        "Content-Type: application/json",
        );
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);

        $data = <<<DATA
        {
        "username": "$username",
        "password": "$password"
        }
        DATA;

        curl_setopt($curl, CURLOPT_POSTFIELDS, $data);

        //for debug only!
        curl_setopt($curl, CURLOPT_SSL_VERIFYHOST, 2);
        curl_setopt($curl, CURLOPT_SSL_VERIFYPEER, true);

        $resp = curl_exec($curl);
        curl_close($curl);

        return json_decode($resp)->access_token ?? false;
    }



}

