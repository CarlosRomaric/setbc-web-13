<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\User;
use App\Models\UserActivity;
use Illuminate\Support\Facades\DB;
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
        $temporaire = bcrypt('12345678');
        $user->password = $temporaire;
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

        $this->attendre();

        /**
         * 🐞 On remettait l'ancienne empreinte SANS CONDITION. Si le support
         * changeait le mot de passe dans Nova (ou l'utilisateur sur son écran)
         * pendant ces 10 secondes, ce nouveau mot de passe était écrasé en
         * silence par l'ancien.
         *
         * On ne restaure donc que si l'empreinte en base est TOUJOURS celle du
         * mot de passe temporaire. La condition est dans la requête elle-même
         * (WHERE password = ...) : la vérification et l'écriture se font en un
         * seul geste, sans fenêtre entre les deux.
         *
         * DB::table() plutôt que $user->save() : $user est la copie en mémoire
         * d'il y a 10 secondes, elle ne sait rien de ce qui a pu changer depuis.
         */
        $restaure = DB::table('users')
            ->where('id', $user->id)
            ->where('password', $temporaire)
            ->update(['password' => $user_password]);

        if ($restaure === 0) {
            $this->warn('Le mot de passe a été changé pendant la fenêtre : ancien mot de passe NON restauré.');
        }

        return 0;
    }

    /**
     * La fenêtre de 10 secondes pendant laquelle « 12345678 » fonctionne.
     * Isolée dans sa propre méthode pour qu'un test puisse la remplacer
     * (et simuler un changement de mot de passe pendant l'attente).
     */
    protected function attendre(): void
    {
        for ($i = 0; $i < 10; $i++) {
            print($i);
            sleep(1);
        }
    }
}
