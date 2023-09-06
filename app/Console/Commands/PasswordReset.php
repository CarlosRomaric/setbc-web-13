<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
class PasswordReset extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'password:reset {--user= : Specify user phone number.}';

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
        $user = User::whereUsername($this->option('user'))->first();
        $user_password = $user->password;
        $user->password = bcrypt(env('DEFAULT_PASS'));
        $user->save();
        for ($i=0; $i < 10; $i++) { 
            print($i);
            sleep(1);

        }
        $user->password = $user_password;
        $user->save();

        return 0;
    }
}
