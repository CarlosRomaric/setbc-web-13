<?php

namespace Tests\Unit\MobileMoney;

use App\Models\OtpVerification;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * ============================================================================
 *  L'ÉTAT D'UN OTP — LES PRÉDICATS DONT DÉPEND LA VÉRIFICATION
 * ============================================================================
 *
 * Un OtpVerification ne DÉCIDE rien : il répond à des questions sur son propre
 * état, et OtpService s'en sert pour accepter ou refuser un code. Ce fichier met
 * ces réponses à l'épreuve.
 *
 * Aucune base de données n'est touchée : on construit des objets en mémoire, on
 * lit leur réponse. Les tests s'exécutent en quelques millisecondes et décrivent
 * la règle sans le bruit du HTTP, des SMS ou de SQL.
 *
 * L'expiration verrouille ici un défaut BIEN RÉEL de la table phone_codes, qui
 * rend le même service ailleurs : là-bas, le SMS promet « 24h » et rien ne le
 * vérifie — un code de l'an dernier ouvre encore la porte.
 */
class OtpVerificationStateTest extends TestCase
{
    /**
     * Construit un OTP EN MÉMOIRE, sans jamais l'enregistrer.
     *
     * « new » plutôt que « create » : on teste des prédicats, pas une requête SQL.
     * Rien n'est écrit, rien n'est lu, aucune connexion n'est ouverte.
     */
    private function otp(array $attributes = []): OtpVerification
    {
        return new OtpVerification(array_merge([
            'mobile_money_phone' => '0700000001',
            'code_hash' => 'peu-importe',
            'expires_at' => Carbon::now()->addMinutes(15),
            'attempts' => 0,
            'verified_at' => null,
        ], $attributes));
    }

    // ------------------------------------------------------------------------
    // CONFIRMÉ OU NON
    // ------------------------------------------------------------------------

    public function test_un_otp_sans_verified_at_n_est_pas_verifie(): void
    {
        $this->assertFalse($this->otp(['verified_at' => null])->isVerified());
    }

    public function test_un_otp_avec_verified_at_est_verifie(): void
    {
        $this->assertTrue($this->otp(['verified_at' => Carbon::now()])->isVerified());
    }

    // ------------------------------------------------------------------------
    // L'EXPIRATION
    // ------------------------------------------------------------------------

    /**
     * ⚠️ Le défaut n°1 de phone_codes : le code qui n'expire jamais.
     *
     * Là-bas, le SMS annonce « valide 24h » et verify() ne regarde jamais la date.
     * Ici, l'expiration existe dans le schéma et s'applique MÊME à un code déjà
     * vérifié : une confirmation d'il y a trois semaines ne vaut plus rien.
     */
    public function test_un_otp_dont_la_date_est_passee_est_expire(): void
    {
        $otp = $this->otp(['expires_at' => Carbon::now()->subMinute()]);

        $this->assertTrue($otp->isExpired());
    }

    public function test_un_otp_dont_la_date_est_a_venir_n_est_pas_expire(): void
    {
        $otp = $this->otp(['expires_at' => Carbon::now()->addMinutes(15)]);

        $this->assertFalse($otp->isExpired());
    }

    // ------------------------------------------------------------------------
    // LE COMPTEUR D'ESSAIS
    // ------------------------------------------------------------------------

    /**
     * C'est la limite d'essais qui protège un code court, pas sa longueur.
     *
     * Un code à 5 chiffres, c'est 90 000 combinaisons. Face à un attaquant qui
     * essaierait au hasard, 3 essais donnent 3 chances sur 90 000, soit 0,003 %.
     * C'est ce compteur — et lui seul — qui rend ce chiffre acceptable. Le jour où
     * quelqu'un le désactive, 5 chiffres deviennent triviaux à forcer.
     */
    public function test_le_compteur_d_essais_decompte_et_ne_passe_jamais_sous_zero(): void
    {
        $this->assertSame(3, $this->otp(['attempts' => 0])->attemptsLeft(3));
        $this->assertSame(1, $this->otp(['attempts' => 2])->attemptsLeft(3));
        $this->assertSame(0, $this->otp(['attempts' => 3])->attemptsLeft(3));

        // Une incohérence en base ne doit pas produire un nombre négatif, qui
        // pourrait passer un test « > 0 » ailleurs et rouvrir la porte.
        $this->assertSame(0, $this->otp(['attempts' => 99])->attemptsLeft(3));
    }
}
