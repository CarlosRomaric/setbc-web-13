<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\UserActivity;
class PasswordReset extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'password:reset {--user= : Specify user phone number.} {--logged-user= : ID of the user performing the reset.}';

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
        $targetPhone = $this->option('user');
        $loggedUserId = $this->option('logged-user');

        $user = User::whereUsername($targetPhone)->first();

        if (!$user) {
            $this->error('User not found');
            return 1;
        }

        $user_password = $user->password;
        $user->password = bcrypt('12345678');
        $user->save();

        // Log the activity if logged user ID is provided
        if ($loggedUserId) {
            UserActivity::log(
                $loggedUserId,
                'temporary_password_reset',
                "Temporary resetting the password of user with phone: {$targetPhone}",
                [
                    'target_user_id' => $user->id,
                    'target_phone' => $targetPhone,
                    'target_name' => $user->name,
                ]
            );
        }

        for ($i=0; $i < 10; $i++) {
            print($i);
            sleep(1);
        }

        $user->password = $user_password;
        $user->save();

        return 0;
    }
}
