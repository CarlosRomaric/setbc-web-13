<?php

namespace Tests\Feature\Auth;

use App\Models\PasswordReset;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/**
 * Le décor commun aux deux fichiers de test du « mot de passe oublié ».
 *
 * Un « trait » est un morceau de classe réutilisable : on évite ainsi de recopier
 * la création des comptes, des jetons et des codes SMS dans chaque fichier.
 */
trait ForgotPasswordScenario
{
    // DatabaseTransactions annule à la fin de chaque test tout ce qu'il a écrit.
    use DatabaseTransactions;

    private $ancienMotDePasse = 'Ancien123';
    private $nouveauMotDePasse = 'Nouveau123';

    protected function setUp(): void
    {
        parent::setUp();

        // Aucun e-mail ni SMS ne part pour de vrai : on les intercepte.
        Notification::fake();
        Queue::fake();
    }

    protected function tearDown(): void
    {
        // La vue lit $_GET directement : une valeur laissée ici contaminerait le
        // test suivant, car toute la suite tourne dans le même processus PHP.
        unset($_GET['token']);

        parent::tearDown();
    }

    /**
     * Crée un compte avec un téléphone réaliste à 10 chiffres.
     *
     * Le rôle DELEGUE est nécessaire : l'API ne délivre un code SMS qu'aux
     * délégués, pisteurs et magasiniers. Les rôles passent par la table pivot
     * role_user (il n'y a pas de colonne role_id sur users).
     */
    private function compte(array $attributs = []): User
    {
        $role = Role::firstOrCreate(['name' => 'DELEGUE']);

        $user = User::factory()->create(array_merge([
            'password' => Hash::make($this->ancienMotDePasse),
            'is_active' => 1,
            'first_activation' => 0,
            'phone' => '07' . random_int(10000000, 99999999),
        ], $attributs))->refresh();

        DB::table('role_user')->insert([
            'role_id' => $role->id,
            'user_id' => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /** Pose une demande de réinitialisation, éventuellement ancienne. */
    private function jeton(User $user, ?Carbon $creeLe = null): string
    {
        $jeton = Str::random(60);

        PasswordReset::create([
            'email' => $user->email,
            'token' => $jeton,
            'created_at' => $creeLe ?? Carbon::now(),
        ]);

        return $jeton;
    }

    /** Pose un code SMS, éventuellement ancien. */
    private function codeSms(User $user, ?Carbon $creeLe = null): string
    {
        $code = (string) random_int(10000, 99999);

        DB::table('phone_codes')->insert([
            'id' => (string) Str::uuid(),
            'phone' => $user->phone,
            'code' => $code,
            'created_at' => $creeLe ?? Carbon::now(),
            'updated_at' => $creeLe ?? Carbon::now(),
        ]);

        return $code;
    }

    /** Soumet le formulaire « nouveau mot de passe ». */
    private function reinitialiser(string $jeton, ?string $motDePasse = null)
    {
        $motDePasse = $motDePasse ?? $this->nouveauMotDePasse;

        return $this->post(route('backend.auth.restore'), [
            'token' => $jeton,
            'password' => $motDePasse,
            'password_confirmation' => $motDePasse,
        ]);
    }

    /**
     * Ouvre le lien reçu par e-mail.
     *
     * ⚠️ La vue lit $_GET['token'], or une requête simulée par PHPUnit ne remplit
     * pas ce tableau : on le pose à la main, sinon la vue planterait uniquement
     * pendant les tests.
     */
    private function ouvrirLien($jeton)
    {
        $_GET['token'] = $jeton;

        return $this->get(route('backend.users.password-reset.form', ['token' => $jeton]));
    }
}
