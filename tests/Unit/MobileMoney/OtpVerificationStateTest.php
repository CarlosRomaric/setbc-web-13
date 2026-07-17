<?php

namespace Tests\Unit\MobileMoney;

use App\Models\OtpVerification;
use Carbon\Carbon;
use Tests\TestCase;

/**
 * ============================================================================
 *  « CET OTP AUTORISE-T-IL UN PAIEMENT ? » — LA RÈGLE, ET RIEN QUE LA RÈGLE
 * ============================================================================
 *
 * OtpVerification::authorizesPayment() est la phrase dont dépend toute la
 * sécurité du dispositif. Elle dit : le producteur a confirmé le numéro, personne
 * ne s'est déjà servi de cette confirmation, et elle n'est pas vieille.
 *
 * Ce fichier la met à l'épreuve cas par cas. Aucune base de données n'est
 * touchée : on construit des objets en mémoire, on lit leur réponse. Les tests
 * s'exécutent donc en quelques millisecondes — et surtout, ils décrivent la règle
 * sans le bruit du HTTP, des SMS ou de SQL.
 *
 * Deux des trois conditions verrouillent ici des défauts BIEN RÉELS de la table
 * phone_codes, qui rend le même service ailleurs dans l'application :
 *
 *   - là-bas, un code n'expire jamais (le SMS promet 24h, rien ne le vérifie) ;
 *   - là-bas, un code n'est jamais consommé : il reste rejouable à l'infini.
 *
 * Si quelqu'un « simplifie » un jour authorizesPayment(), ces tests diront
 * précisément laquelle des trois protections il vient de retirer.
 */
class OtpVerificationStateTest extends TestCase
{
    /**
     * Construit un OTP EN MÉMOIRE, sans jamais l'enregistrer.
     *
     * « new » plutôt que « create » : on teste une règle de décision, pas une
     * requête SQL. Rien n'est écrit, rien n'est lu, aucune connexion n'est ouverte.
     */
    private function otp(array $attributes = []): OtpVerification
    {
        return new OtpVerification(array_merge([
            'mobile_money_phone' => '0700000001',
            'code_hash' => 'peu-importe',
            'expires_at' => Carbon::now()->addMinutes(15),
            'attempts' => 0,
            'verified_at' => null,
            'purchase_reference' => null,
        ], $attributes));
    }

    // ------------------------------------------------------------------------
    // LE SEUL CAS QUI AUTORISE UN PAIEMENT
    // ------------------------------------------------------------------------

    public function test_un_otp_verifie_frais_et_inutilise_autorise_le_paiement(): void
    {
        $otp = $this->otp(['verified_at' => Carbon::now()]);

        $this->assertTrue($otp->authorizesPayment());
    }

    // ------------------------------------------------------------------------
    // LES TROIS CAS QUI L'INTERDISENT
    // ------------------------------------------------------------------------

    /** Sans confirmation du producteur, il ne s'est rien passé. */
    public function test_un_otp_jamais_verifie_n_autorise_rien(): void
    {
        $otp = $this->otp(['verified_at' => null]);

        $this->assertFalse($otp->authorizesPayment());
    }

    /**
     * ⚠️ Le défaut n°1 de phone_codes : le code qui n'expire jamais.
     *
     * Là-bas, le SMS annonce « valide 24h » et verify() ne regarde jamais la date.
     * Un code de l'an dernier ouvre encore la porte. Ici, l'expiration s'applique
     * MÊME à un code déjà vérifié : une confirmation d'il y a trois semaines
     * n'autorise pas un paiement aujourd'hui.
     */
    public function test_un_otp_verifie_mais_expire_n_autorise_plus_rien(): void
    {
        $otp = $this->otp([
            'verified_at' => Carbon::now()->subMinutes(30),
            'expires_at' => Carbon::now()->subMinute(),
        ]);

        $this->assertTrue($otp->isVerified(), 'Le producteur avait bien confirmé...');
        $this->assertTrue($otp->isExpired(), '...mais la confirmation a expiré.');
        $this->assertFalse($otp->authorizesPayment());
    }

    /**
     * ⚠️ Le défaut n°2 de phone_codes : le code jamais consommé, donc rejouable.
     *
     * Une confirmation autorise UN paiement, pas une série. Dès qu'un achat s'en
     * est servi (purchase_reference renseignée), elle est éteinte. Sans cette
     * règle, un délégué pourrait faire confirmer un numéro une fois, puis y
     * envoyer autant de paiements qu'il veut — c'est très exactement la
     * « réutilisation croisée » qu'on veut interdire.
     */
    public function test_un_otp_deja_utilise_par_un_achat_n_autorise_plus_rien(): void
    {
        $otp = $this->otp([
            'verified_at' => Carbon::now(),
            'purchase_reference' => 'P-123-456',
        ]);

        $this->assertTrue($otp->isConsumed());
        $this->assertFalse($otp->authorizesPayment());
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
