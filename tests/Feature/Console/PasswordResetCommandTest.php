<?php

namespace Tests\Feature\Console;

use App\Console\Commands\PasswordReset;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\TestCase;

/**
 * ============================================================================
 *  password:reset — LE « RESET TEMPORAIRE » DES DÉVELOPPEURS
 * ============================================================================
 *
 * La commande met « 12345678 » comme mot de passe pendant 10 secondes (le
 * temps pour un développeur d'entrer dans le compte), puis remet l'ancien.
 *
 * 🐞 Elle remettait l'ancien SANS CONDITION : un mot de passe changé pendant
 * ces 10 secondes (dans Nova, ou par l'utilisateur) était écrasé en silence.
 *
 * Pour tester sans attendre 10 vraies secondes, on fabrique une petite
 * sous-classe dont la méthode attendre() est remplacée par une fonction de
 * notre choix : « ne rien faire », ou « changer le mot de passe ».
 */
class PasswordResetCommandTest extends TestCase
{
    use DatabaseTransactions;

    /** Lance la commande avec, à la place des 10 secondes, la fonction donnée. */
    private function lancer(User $compte, callable $pendantLaFenetre): string
    {
        $commande = new class extends PasswordReset {
            /** @var callable */
            public $pendant;

            protected function attendre(): void
            {
                ($this->pendant)();
            }
        };
        $commande->pendant = $pendantLaFenetre;
        $commande->setLaravel($this->app);

        $sortie = new BufferedOutput();
        $commande->run(new ArrayInput(['--user' => $compte->username]), $sortie);

        return $sortie->fetch();
    }

    private function empreinte(User $compte): string
    {
        return (string) DB::table('users')->where('id', $compte->id)->value('password');
    }

    /** @test */
    public function sans_changement_pendant_la_fenetre_l_ancien_mot_de_passe_revient()
    {
        $compte = User::factory()->create(['password' => Hash::make('Original2026')]);
        $avant = $this->empreinte($compte);

        $pendant = null;
        $this->lancer($compte, function () use ($compte, &$pendant) {
            $pendant = $this->empreinte($compte);
        });

        // Pendant la fenêtre, c'est bien « 12345678 » qui marchait…
        $this->assertTrue(Hash::check('12345678', $pendant));
        // …et après, l'ancien mot de passe est de retour, à l'identique.
        $this->assertSame($avant, $this->empreinte($compte));
    }

    /** @test */
    public function un_changement_pendant_la_fenetre_n_est_pas_ecrase()
    {
        $compte = User::factory()->create(['password' => Hash::make('Original2026')]);

        $sortie = $this->lancer($compte, function () use ($compte) {
            // Le support change le mot de passe pendant les 10 secondes.
            DB::table('users')->where('id', $compte->id)->update(['password' => Hash::make('ChoisiNova2026')]);
        });

        $this->assertTrue(Hash::check('ChoisiNova2026', $this->empreinte($compte)), 'Le changement a été écrasé.');
        $this->assertStringContainsString('NON restauré', $sortie);
    }
}
