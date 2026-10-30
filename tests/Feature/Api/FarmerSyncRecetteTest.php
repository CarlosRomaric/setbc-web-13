<?php

namespace Tests\Feature\Api;

use App\Jobs\SendSmsJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  RECETTE — POST /api/v1/farmers-synchronisation, par la VRAIE route HTTP
 * ============================================================================
 *
 * FarmerSyncIntegriteTest appelle le contrôleur directement. Ici on passe par
 * la route, comme le ferait l'application mobile : le middleware auth:api, le
 * routage et la sérialisation JSON sont donc aussi vérifiés.
 *
 * Les cas couverts sont ceux qu'un testeur cherche en premier sur une synchro
 * mobile : le REJEU (réseau lent → le mobile renvoie le même lot), la panne en
 * plein milieu (rien ne doit être à moitié écrit, aucun SMS ne doit partir),
 * les doublons, les accents, et le contrat avec PurchaseController (clé Redis).
 *
 * Passport::actingAs($user) remplace le jeton : c'est l'équivalent, en test,
 * d'un mobile connecté avec le compte de ce délégué.
 */
class FarmerSyncRecetteTest extends TestCase
{
    use DatabaseTransactions;

    private const URL = '/api/v1/farmers-synchronisation';

    private Agribusiness $coop;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        // Aucun SMS réel : on intercepte les jobs pour les inspecter.
        Bus::fake();

        $dr = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $this->coop = Agribusiness::factory()->forDelegation($dr)->create(['name' => 'COOP RECETTE']);
        $this->delegue = User::factory()->coop($this->coop)->create(['departement' => 'Grand-Lahou']);
    }

    /** Un producteur réaliste (numéro ivoirien à 10 chiffres, préfixe 07). */
    private function producteur(array $surcharge = []): array
    {
        return array_merge([
            'identifier' => 'RCT0000001',
            'lastname' => 'KOFFI',
            'firstname' => 'YAO',
            'phone' => '0701020304',
            'residence' => 'Dokpodon',
            'birthday' => '1975-06-15',
            'birth_place' => 'Grand-Lahou',
        ], $surcharge);
    }

    private function envoyer(array $farmers, array $extra = [])
    {
        Passport::actingAs($this->delegue);

        return $this->postJson(self::URL, array_merge([
            'user_id' => (string) $this->delegue->id,
            'farmers' => $farmers,
        ], $extra));
    }

    // ============================================================ ACCÈS

    /** R01 — Sans jeton, la route est fermée. */
    public function test_r01_sans_jeton_la_synchro_est_refusee(): void
    {
        $this->postJson(self::URL, ['farmers' => [$this->producteur()]])->assertStatus(401);

        $this->assertNull(Farmer::where('identifier', 'RCT0000001')->first());
    }

    /** R02 — Compatibilité : un mobile qui n'envoie pas user_id fonctionne. */
    public function test_r02_sans_user_id_le_delegue_du_jeton_est_utilise(): void
    {
        Passport::actingAs($this->delegue);

        $this->postJson(self::URL, ['farmers' => [$this->producteur()]])
            ->assertOk()
            ->assertJsonPath('data.created', 1);

        $this->assertSame((string) $this->coop->id, (string) Farmer::where('identifier', 'RCT0000001')->value('agribusiness_id'));
    }

    /** R03 — Un délégué sans département est refusé, rien n'est écrit. */
    public function test_r03_delegue_sans_departement_refuse(): void
    {
        $this->delegue->update(['departement' => null]);

        $this->envoyer([$this->producteur()])->assertStatus(400);

        $this->assertNull(Farmer::where('identifier', 'RCT0000001')->first());
    }

    // ============================================================ NOMINAL

    /** R04 — Parcours nominal : création complète, trace et SMS. */
    public function test_r04_creation_nominale_complete(): void
    {
        $this->envoyer([$this->producteur(['other_phone' => '0501020304'])])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.updated', 0)
            ->assertJsonPath('data.conflicts_count', 0);

        $farmer = Farmer::where('identifier', 'RCT0000001')->first();
        $this->assertSame('-2', (string) $farmer->kyc, 'Un pré-enregistré naît avec le KYC -2.');
        $this->assertSame('ABIDJAN', $farmer->delegation);
        $this->assertSame('Grand-Lahou', $farmer->departement);
        $this->assertSame('1975-06-15', substr((string) $farmer->birthday, 0, 10));

        $this->assertSame(1, DB::table('farmer_syncs')
            ->where('farmer_id', $farmer->id)->where('action', 'created')->where('user_id', $this->delegue->id)->count());

        // Le SMS part sur la file « sms », vers les DEUX numéros du producteur.
        Bus::assertDispatched(SendSmsJob::class, function (SendSmsJob $job) {
            return $job->queue === 'sms'
                && $job->contacts === ['0701020304', '0501020304']
                && str_contains($job->content, 'Coopérative: COOP RECETTE')
                && str_contains($job->content, 'Matricule: RCT0000001');
        });
    }

    /** R05 — Accents et caractères spéciaux conservés de bout en bout. */
    public function test_r05_les_accents_sont_conserves(): void
    {
        $this->envoyer([$this->producteur([
            'lastname' => "N'GUESSAN",
            'firstname' => 'Aïcha Hélène',
            'residence' => 'Méagui',
        ])])->assertOk();

        $farmer = Farmer::where('identifier', 'RCT0000001')->first();
        $this->assertSame('Aïcha Hélène', $farmer->firstname);
        $this->assertSame("N'GUESSAN", $farmer->lastname);
        $this->assertSame('Méagui', $farmer->residence);

        Bus::assertDispatched(SendSmsJob::class, fn (SendSmsJob $job) => str_starts_with($job->content, 'Bonjour Aïcha Hélène,'));
    }

    // ============================================================ REJEU

    /**
     * R06 — REJEU : le mobile renvoie exactement le même lot (réseau coupé avant
     * la réponse). Rien ne doit être créé deux fois, aucun SMS ne doit repartir,
     * et le lot ne doit pas être classé en doublons.
     */
    public function test_r06_rejeu_du_meme_lot_est_idempotent(): void
    {
        $lot = [
            $this->producteur(),
            $this->producteur(['identifier' => 'RCT0000002', 'phone' => '0701020305']),
        ];

        $this->envoyer($lot)->assertOk()->assertJsonPath('data.created', 2);
        Bus::assertDispatchedTimes(SendSmsJob::class, 2);

        $this->envoyer($lot)
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.updated', 2)
            ->assertJsonPath('data.duplicates_count', 0);

        // Toujours 2 SMS au total : le rejeu n'en a envoyé aucun.
        Bus::assertDispatchedTimes(SendSmsJob::class, 2);
        $this->assertSame(1, Farmer::where('identifier', 'RCT0000001')->count());
    }

    // ============================================================ DOUBLONS

    /**
     * R07 — Numéro déjà porté par un AUTRE producteur : écarté, et la clé Redis
     * lue par PurchaseController::storeFromSms est posée (sinon l'achat que le
     * mobile enverra pour ce producteur échouera).
     */
    public function test_r07_numero_d_un_autre_producteur_ecarte_et_cle_redis_posee(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->create(['identifier' => 'DEJALA0001', 'phone' => '0701020304']);

        Redis::shouldReceive('set')->once()->with('Farmer:sync:RCT0000001', '0701020304');

        $this->envoyer([$this->producteur()])
            ->assertOk()
            ->assertJsonPath('status', 'partial_success')
            ->assertJsonPath('data.duplicates_count', 1)
            ->assertJsonPath('data.duplicates.0.duplicate_numbers', ['0701020304']);

        $this->assertNull(Farmer::where('identifier', 'RCT0000001')->first());
        Bus::assertNotDispatched(SendSmsJob::class);
    }

    /** R08 — Deux producteurs du MÊME lot avec le même numéro : le 1er passe. */
    public function test_r08_deux_producteurs_du_lot_partagent_un_numero(): void
    {
        $this->envoyer([
            $this->producteur(),
            $this->producteur(['identifier' => 'RCT0000002']), // même phone
        ])
            ->assertOk()
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.duplicates_count', 1)
            ->assertJsonPath('data.duplicates.0.identifier', 'RCT0000002');
    }

    /** R09 — other_phone d'un producteur = phone d'un autre en base : doublon. */
    public function test_r09_le_second_numero_est_aussi_controle(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->create(['identifier' => 'DEJALA0001', 'phone' => '0509090909']);

        $this->envoyer([$this->producteur(['other_phone' => '0509090909'])])
            ->assertOk()
            ->assertJsonPath('data.duplicates_count', 1);

        $this->assertNull(Farmer::where('identifier', 'RCT0000001')->first());
    }

    // ============================================================ MISE À JOUR

    /** R10 — Producteur connu SANS coopérative : rattaché, KYC conservé. */
    public function test_r10_producteur_sans_cooperative_est_rattache(): void
    {
        Farmer::factory()->create(['identifier' => 'RCT0000001', 'phone' => '0701020304', 'kyc' => '0']);

        $this->envoyer([$this->producteur()])->assertOk()->assertJsonPath('data.updated', 1);

        $farmer = Farmer::where('identifier', 'RCT0000001')->first();
        $this->assertSame((string) $this->coop->id, (string) $farmer->agribusiness_id);
        $this->assertSame('0', (string) $farmer->kyc);
    }

    /** R11 — Mise à jour sans date de naissance : la date connue n'est pas effacée. */
    public function test_r11_un_champ_omis_n_efface_pas_la_valeur_connue(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->create([
            'identifier' => 'RCT0000001',
            'phone' => '0701020304',
            'birthday' => '1960-01-01',
            'birth_place' => 'Fresco',
        ]);

        $sansDate = $this->producteur(['residence' => 'Lahou-Kpanda']);
        unset($sansDate['birthday'], $sansDate['birth_place']);

        $this->envoyer([$sansDate])->assertOk()->assertJsonPath('data.updated', 1);

        $farmer = Farmer::where('identifier', 'RCT0000001')->first();
        $this->assertSame('Lahou-Kpanda', $farmer->residence);
        $this->assertSame('1960-01-01', substr((string) $farmer->birthday, 0, 10));
        $this->assertSame('Fresco', $farmer->birth_place);
    }

    /** R12 — Changement de numéro vers un numéro libre : appliqué. */
    public function test_r12_changement_de_numero_vers_un_numero_libre(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->create(['identifier' => 'RCT0000001', 'phone' => '0701020304']);

        $this->envoyer([$this->producteur(['phone' => '0711111111'])])->assertOk()->assertJsonPath('data.updated', 1);

        $this->assertSame('0711111111', Farmer::where('identifier', 'RCT0000001')->value('phone'));
    }

    /** R13 — Lot mixte : un conflit d'une autre coop n'empêche pas les autres. */
    public function test_r13_lot_mixte_conflit_et_creation(): void
    {
        $autreCoop = Agribusiness::factory()->forDelegation(Delegation::first())->create();
        Farmer::factory()->forAgribusiness($autreCoop)->create(['identifier' => 'AUTRE00001', 'phone' => '0722222222']);

        $this->envoyer([
            $this->producteur(['identifier' => 'AUTRE00001', 'phone' => '0722222222']),
            $this->producteur(),
        ])
            ->assertOk()
            ->assertJsonPath('status', 'partial_success')
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.conflicts.0.identifier', 'AUTRE00001');

        $this->assertNotNull(Farmer::where('identifier', 'RCT0000001')->first());
    }

    // ============================================================ VALIDATION

    /** R14 — Corps de requête invalide : 422. */
    public function test_r14_lot_absent_ou_mal_forme(): void
    {
        Passport::actingAs($this->delegue);

        $this->postJson(self::URL, [])->assertStatus(422)->assertJsonValidationErrors('farmers', 'errors');
        $this->postJson(self::URL, ['farmers' => 'pas-un-tableau'])->assertStatus(422);
    }

    /** R15 — Éléments invalides du lot : écartés un par un, les autres passent. */
    public function test_r15_elements_invalides_ecartes_individuellement(): void
    {
        $this->envoyer([
            'texte-au-lieu-d-un-objet',
            $this->producteur(['identifier' => 'COURT00001', 'phone' => '070102030']), // 9 chiffres
            $this->producteur(['identifier' => 'SANSNOM001', 'phone' => '0733333333', 'lastname' => '']),
            $this->producteur(),
        ])
            ->assertOk()
            ->assertJsonPath('status', 'partial_success')
            ->assertJsonPath('data.created', 1)
            ->assertJsonPath('data.invalid_count', 3);
    }

    // ============================================================ PANNE

    /**
     * R16 — Panne de la base APRÈS l'écriture des producteurs (sur farmer_syncs) :
     *  - tout est annulé (pas de producteur à moitié synchronisé) ;
     *  - aucun SMS « enregistrement effectué » ne part ;
     *  - la réponse ne révèle ni le message SQL, ni le fichier, ni la classe.
     *
     * On simule la panne avec DB::listen : l'écouteur est appelé juste après
     * chaque requête, une exception levée là remonte comme une erreur SQL.
     */
    public function test_r16_panne_base_rien_n_est_ecrit_ni_envoye(): void
    {
        DB::listen(function ($query) {
            if (str_contains($query->sql, 'farmer_syncs')) {
                throw new \RuntimeException('SQLSTATE[42000] secret: table interne farmer_syncs');
            }
        });

        $reponse = $this->envoyer([$this->producteur()]);

        $reponse->assertStatus(500)
            ->assertJsonPath('status', 'error')
            ->assertJsonStructure(['reference'])
            ->assertJsonMissing(['error_details'])
            ->assertJsonMissing(['error_location']);
        $this->assertStringNotContainsString('SQLSTATE', $reponse->getContent());
        $this->assertStringNotContainsString('FarmerController', $reponse->getContent());

        $this->assertNull(Farmer::where('identifier', 'RCT0000001')->first());
        Bus::assertNotDispatched(SendSmsJob::class);
    }
}
