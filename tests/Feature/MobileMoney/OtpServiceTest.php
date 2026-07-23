<?php

namespace Tests\Feature\MobileMoney;

use App\Models\Farmer;
use App\Models\OtpVerification;
use App\Models\User;
use App\Services\MobileMoney\MobileMoneyPhoneTakenException;
use App\Services\MobileMoney\OtpResult;
use App\Services\MobileMoney\OtpService;
use App\Services\MobileMoney\OtpThrottledException;
use App\Services\Sms\SmsGatewayException;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\Support\FakeSmsGateway;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE SERVICE OTP — LÀ OÙ LA SÉCURITÉ SE JOUE VRAIMENT
 * ============================================================================
 *
 * OtpVerificationStateTest vérifie la RÈGLE (« cet objet autorise-t-il un
 * paiement ? »). Ce fichier-ci vérifie le PARCOURS : ce qui est écrit en base, ce
 * qui part par SMS, et ce qui se passe quand ça tourne mal.
 *
 * Plusieurs de ces tests n'existent que parce qu'on a lu PhoneCodeController et
 * la table phone_codes avant d'écrire cette fonctionnalité. Chacun de leurs
 * défauts est devenu un test ici. C'est le meilleur usage qu'on pouvait faire de
 * ce code : s'en servir comme d'une liste de pièges connus.
 */
class OtpServiceTest extends TestCase
{
    use DatabaseTransactions;

    private FakeSmsGateway $sms;
    private OtpService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->sms = new FakeSmsGateway();
        $this->service = new OtpService($this->sms);

        // On fige les réglages : un test ne doit pas dépendre du .env de la machine
        // qui l'exécute, sinon il passe chez l'un et casse chez l'autre.
        config([
            'otp.length' => 5,
            'otp.ttl_minutes' => 15,
            'otp.max_attempts' => 3,
            'otp.resend_delay_seconds' => 60,
        ]);
    }

    private function farmer(): Farmer
    {
        return Farmer::factory()->create(['phone' => '0500000000']);
    }

    private function delegue(): User
    {
        return User::factory()->create(['type' => 'DELEGUE']);
    }

    // ------------------------------------------------------------------------
    // L'ENVOI
    // ------------------------------------------------------------------------

    public function test_l_envoi_transmet_un_code_a_5_chiffres_et_enregistre_une_ligne(): void
    {
        $farmer = $this->farmer();

        $otp = $this->service->send($farmer, '0700000001', $this->delegue());

        $this->assertCount(1, $this->sms->sent);
        // Le code part sur le téléphone DU PRODUCTEUR, pas sur le numéro Mobile
        // Money saisi : c'est ce qui prouve son consentement (voir OtpService).
        $this->assertSame([$farmer->phone], $this->sms->recipients());
        $this->assertMatchesRegularExpression('/\b\d{5}\b/', $this->sms->lastMessage());
        // …et le SMS rappelle quel numéro est confirmé, pour qu'il ne valide pas à l'aveugle.
        $this->assertStringContainsString('0700000001', $this->sms->lastMessage());

        $this->assertSame('0700000001', $otp->mobile_money_phone);
        $this->assertNull($otp->verified_at);
        $this->assertSame(0, $otp->attempts);
    }

    /**
     * ⚠️ Le code n'est JAMAIS stocké en clair.
     *
     * phone_codes stocke le code tel quel : qui lit la base peut réinitialiser
     * n'importe quel mot de passe. Ici, la base ne contient qu'une empreinte
     * bcrypt, dont on ne peut pas déduire le code.
     */
    public function test_le_code_est_hache_en_base_et_jamais_lisible(): void
    {
        $farmer = $this->farmer();

        $this->service->send($farmer, '0700000001', $this->delegue());
        $code = $this->sms->lastCode();

        $otp = OtpVerification::query()->where('farmer_id', $farmer->id)->first();

        $this->assertNotSame($code, $otp->code_hash, 'Le code est stocké EN CLAIR !');
        $this->assertStringNotContainsString($code, $otp->code_hash);
        $this->assertTrue(Hash::check($code, $otp->code_hash), "L'empreinte ne correspond pas au code envoyé.");
    }

    /**
     * Le numéro du producteur est FIGÉ au moment de la demande.
     *
     * On le recopie au lieu de le relire plus tard : si sa fiche change ensuite, la
     * preuve doit dire ce qui était vrai à l'instant du consentement. Une preuve
     * qui bouge avec le temps ne prouve rien.
     */
    public function test_le_numero_du_producteur_est_fige_dans_la_preuve(): void
    {
        $farmer = $this->farmer();

        $otp = $this->service->send($farmer, '0700000001', $this->delegue());

        $farmer->update(['phone' => '0599999999']);

        $this->assertSame('0500000000', $otp->fresh()->farmer_phone);
    }

    /** Le délégué à l'origine de la demande est tracé : c'est le point de la table. */
    public function test_le_delegue_est_trace(): void
    {
        $delegue = $this->delegue();

        $otp = $this->service->send($this->farmer(), '0700000001', $delegue);

        $this->assertSame((string) $delegue->id, (string) $otp->created_by);
    }

    /**
     * ⚠️ Si le SMS ne part pas, RIEN n'est écrit.
     *
     * C'est la raison de l'ordre des opérations dans send() : SMS d'abord, base
     * ensuite. Sans ça, chaque panne de la passerelle laisserait derrière elle une
     * ligne d'OTP que personne ne pourra jamais utiliser — et le compteur
     * anti-renvoi, lui, la verrait et bloquerait le délégué pendant une minute
     * pour un code qui n'existe pas.
     */
    public function test_si_le_sms_echoue_aucune_ligne_n_est_creee(): void
    {
        $this->sms->shouldFail = true;
        $farmer = $this->farmer();

        try {
            $this->service->send($farmer, '0700000001', $this->delegue());
            $this->fail("L'échec d'envoi aurait dû lever une exception.");
        } catch (SmsGatewayException $e) {
            // C'est le comportement attendu.
        }

        $this->assertSame(0, OtpVerification::query()->where('farmer_id', $farmer->id)->count());
    }

    /**
     * Une nouvelle demande périme l'ancien code.
     *
     * Sinon deux codes vivraient en parallèle, et le plus ancien — peut-être lu
     * par-dessus l'épaule du producteur — continuerait d'ouvrir la porte.
     */
    public function test_un_nouvel_envoi_perime_le_code_precedent(): void
    {
        $farmer = $this->farmer();
        $delegue = $this->delegue();

        $premier = $this->service->send($farmer, '0700000001', $delegue);
        $codePremier = $this->sms->lastCode();

        // On recule la création pour passer le garde anti-renvoi.
        $premier->update(['created_at' => Carbon::now()->subMinutes(5)]);

        $this->service->send($farmer, '0700000001', $delegue);

        $this->assertTrue($premier->fresh()->isExpired(), "L'ancien code est toujours vivant.");

        // Et concrètement : l'ancien code ne vérifie plus.
        $resultat = $this->service->verify($farmer, '0700000001', $codePremier);
        $this->assertFalse($resultat->isValid());
    }

    /** Deux envois coup sur coup : le second est refusé (anti-flood, chaque SMS coûte). */
    public function test_deux_envois_coup_sur_coup_sont_refuses(): void
    {
        $farmer = $this->farmer();
        $delegue = $this->delegue();

        $this->service->send($farmer, '0700000001', $delegue);

        $this->expectException(OtpThrottledException::class);
        $this->service->send($farmer, '0700000001', $delegue);
    }

    // ------------------------------------------------------------------------
    // LA VÉRIFICATION
    // ------------------------------------------------------------------------

    public function test_le_bon_code_est_accepte_et_la_confirmation_enregistree(): void
    {
        $farmer = $this->farmer();
        $otp = $this->service->send($farmer, '0700000001', $this->delegue());

        $resultat = $this->service->verify($farmer, '0700000001', $this->sms->lastCode());

        $this->assertTrue($resultat->isValid());
        $this->assertNotNull($otp->fresh()->verified_at);
    }

    // ------------------------------------------------------------------------
    // L'ENREGISTREMENT DU NUMÉRO SUR LA FICHE DU PRODUCTEUR
    // ------------------------------------------------------------------------

    /**
     * La confirmation est le SEUL moment où l'on a la preuve de l'accord du
     * producteur : c'est donc là, et pas à l'achat, que le numéro se rattache
     * définitivement à sa fiche.
     */
    public function test_un_code_valide_enregistre_le_numero_sur_le_producteur(): void
    {
        $farmer = $this->farmer();
        $this->assertNull($farmer->phone_mobile_money, 'Aucun numéro ne doit être rattaché au départ.');

        $this->service->send($farmer, '0700000001', $this->delegue());
        $this->service->verify($farmer, '0700000001', $this->sms->lastCode());

        $this->assertSame('0700000001', $farmer->fresh()->phone_mobile_money);
    }

    /** Un code faux ne rattache rien : seule une confirmation réussie engage. */
    public function test_un_code_faux_n_enregistre_aucun_numero(): void
    {
        $farmer = $this->farmer();

        $this->service->send($farmer, '0700000001', $this->delegue());
        $this->service->verify($farmer, '0700000001', '00000');

        $this->assertNull($farmer->fresh()->phone_mobile_money);
    }

    /**
     * Un compte Mobile Money n'appartient qu'à UN producteur.
     *
     * Sans cette règle, deux producteurs pourraient désigner le même compte et
     * l'argent du premier finirait chez le second. Le refus tombe AVANT l'envoi :
     * on ne paie pas un SMS pour un numéro qu'on refusera de toute façon.
     */
    public function test_un_numero_deja_pris_par_un_autre_producteur_est_refuse(): void
    {
        $autre = $this->farmer();
        $autre->phone_mobile_money = '0700000001';
        $autre->save();

        $farmer = $this->farmer();

        $this->expectException(MobileMoneyPhoneTakenException::class);

        try {
            $this->service->send($farmer, '0700000001', $this->delegue());
        } finally {
            $this->assertCount(0, $this->sms->sent, 'Aucun SMS ne doit partir pour un numéro déjà pris.');
        }
    }

    /** Re-confirmer SON PROPRE numéro reste possible : l'unicité ne vise que les autres. */
    public function test_un_producteur_peut_reconfirmer_son_propre_numero(): void
    {
        $farmer = $this->farmer();
        $farmer->phone_mobile_money = '0700000001';
        $farmer->save();

        $otp = $this->service->send($farmer, '0700000001', $this->delegue());

        $this->assertSame('0700000001', $otp->mobile_money_phone);
        $this->assertCount(1, $this->sms->sent);
    }

    public function test_un_mauvais_code_est_refuse_et_decompte_un_essai(): void
    {
        $farmer = $this->farmer();
        $otp = $this->service->send($farmer, '0700000001', $this->delegue());

        $resultat = $this->service->verify($farmer, '0700000001', '00000');

        $this->assertSame(OtpResult::INVALID, $resultat->code);
        $this->assertSame(2, $resultat->attemptsLeft, "Le mobile doit pouvoir dire « il vous reste 2 essais ».");
        $this->assertSame(1, $otp->fresh()->attempts);
        $this->assertNull($otp->fresh()->verified_at);
    }

    /**
     * ⚠️ Le défaut n°1 de phone_codes : le code qui n'expire jamais.
     *
     * Là-bas, le SMS promet « valide 24h » et verify() ne regarde JAMAIS la date.
     * Un code de l'an dernier fonctionne encore. Ici, il est refusé — et avec un
     * verdict distinct d'« invalide », pour que le mobile dise « demandez un
     * nouveau code » plutôt que de laisser retaper dans le vide.
     */
    public function test_un_code_expire_est_refuse_avec_son_propre_verdict(): void
    {
        $farmer = $this->farmer();
        $otp = $this->service->send($farmer, '0700000001', $this->delegue());
        $code = $this->sms->lastCode();

        $otp->update(['expires_at' => Carbon::now()->subMinute()]);

        $resultat = $this->service->verify($farmer, '0700000001', $code);

        $this->assertSame(OtpResult::EXPIRED, $resultat->code);
        $this->assertNull($otp->fresh()->verified_at);
    }

    /**
     * Après 3 essais ratés, le code est MORT — même si on tape enfin le bon.
     *
     * C'est ce compteur, et lui seul, qui rend un code à 5 chiffres acceptable :
     * 3 chances sur 90 000, soit 0,003 %. Sans lui, 90 000 essais suffiraient à
     * confirmer n'importe quel numéro. Ce test est le garde-fou du garde-fou.
     */
    public function test_apres_trois_essais_rates_le_bon_code_ne_marche_plus(): void
    {
        $farmer = $this->farmer();
        $this->service->send($farmer, '0700000001', $this->delegue());
        $bonCode = $this->sms->lastCode();

        $this->service->verify($farmer, '0700000001', '00001');
        $this->service->verify($farmer, '0700000001', '00002');
        $this->service->verify($farmer, '0700000001', '00003');

        $resultat = $this->service->verify($farmer, '0700000001', $bonCode);

        $this->assertSame(OtpResult::MAX_ATTEMPTS, $resultat->code);
    }

    /** Aucune demande en cours : verdict dédié, et surtout aucun plantage. */
    public function test_verifier_sans_demande_en_cours_renvoie_not_found(): void
    {
        $resultat = $this->service->verify($this->farmer(), '0700000001', '12345');

        $this->assertSame(OtpResult::NOT_FOUND, $resultat->code);
    }

    /**
     * ⚠️ Le code d'un numéro ne confirme pas un AUTRE numéro.
     *
     * C'est la « réutilisation croisée » à interdire : sans ce cloisonnement, un
     * délégué ferait confirmer un numéro anodin par le producteur, puis
     * réutiliserait le code pour valider le sien.
     */
    public function test_un_code_ne_confirme_que_le_numero_pour_lequel_il_a_ete_emis(): void
    {
        $farmer = $this->farmer();
        $this->service->send($farmer, '0700000001', $this->delegue());
        $code = $this->sms->lastCode();

        $resultat = $this->service->verify($farmer, '0788888888', $code);

        $this->assertSame(OtpResult::NOT_FOUND, $resultat->code);
    }

    /** Et le code d'un producteur ne confirme rien pour un autre producteur. */
    public function test_un_code_ne_vaut_que_pour_le_producteur_qui_l_a_demande(): void
    {
        $farmer = $this->farmer();
        $autre = Farmer::factory()->create(['phone' => '0511111111']);

        $this->service->send($farmer, '0700000001', $this->delegue());
        $code = $this->sms->lastCode();

        $resultat = $this->service->verify($autre, '0700000001', $code);

        $this->assertSame(OtpResult::NOT_FOUND, $resultat->code);
    }

    // ------------------------------------------------------------------------
    // L'AUTORISATION ET LA CONSOMMATION
    // ------------------------------------------------------------------------

    public function test_un_numero_confirme_autorise_le_paiement(): void
    {
        $farmer = $this->farmer();
        $this->service->send($farmer, '0700000001', $this->delegue());
        $this->service->verify($farmer, '0700000001', $this->sms->lastCode());

        $this->assertNotNull($this->service->authorizationFor($farmer, '0700000001'));
    }

    public function test_un_numero_non_confirme_n_autorise_rien(): void
    {
        $farmer = $this->farmer();
        $this->service->send($farmer, '0700000001', $this->delegue());

        $this->assertNull($this->service->authorizationFor($farmer, '0700000001'));
    }

    /**
     * ⚠️ Le défaut n°2 de phone_codes : une confirmation autorise UN paiement.
     *
     * Là-bas, le code n'est jamais consommé : il reste rejouable indéfiniment. Ici,
     * une fois qu'un achat s'en est servi, la confirmation est éteinte. Sans cela,
     * un délégué ferait confirmer un numéro une fois, puis y enverrait autant de
     * paiements qu'il le souhaite.
     */
    public function test_une_confirmation_ne_sert_qu_une_seule_fois(): void
    {
        $farmer = $this->farmer();
        $this->service->send($farmer, '0700000001', $this->delegue());
        $this->service->verify($farmer, '0700000001', $this->sms->lastCode());

        $otp = $this->service->authorizationFor($farmer, '0700000001');
        $this->assertTrue($this->service->consume($otp, 'P-111-222'));

        // La référence de l'achat est inscrite : c'est le lien transaction ↔ numéro.
        $this->assertSame('P-111-222', $otp->fresh()->purchase_reference);

        // Et la confirmation n'autorise plus rien.
        $this->assertNull($this->service->authorizationFor($farmer, '0700000001'));
    }

    /**
     * Deux achats ne peuvent pas consommer la même confirmation.
     *
     * consume() s'appuie sur une mise à jour CONDITIONNELLE (« where
     * purchase_reference is null ») : c'est la base qui arbitre, en une opération
     * atomique. Le second appel voit zéro ligne modifiée et renvoie false. Un test
     * « if déjà consommé » suivi d'un « save() » laisserait, lui, une fenêtre entre
     * les deux — et deux paiements passeraient.
     */
    public function test_deux_achats_ne_peuvent_pas_consommer_la_meme_confirmation(): void
    {
        $farmer = $this->farmer();
        $this->service->send($farmer, '0700000001', $this->delegue());
        $this->service->verify($farmer, '0700000001', $this->sms->lastCode());

        $otp = $this->service->authorizationFor($farmer, '0700000001');

        $this->assertTrue($this->service->consume($otp, 'P-111-222'));
        $this->assertFalse(
            $this->service->consume($otp, 'P-333-444'),
            'Un second achat a consommé la même confirmation !'
        );

        $this->assertSame('P-111-222', $otp->fresh()->purchase_reference);
    }
}
