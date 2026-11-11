<?php

namespace Tests\Feature\Api;

use App\Http\Controllers\API\FarmerController;
use App\Jobs\SendSmsJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Farmer;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  QUOTA DE PRÉ-ENREGISTREMENT : agribusinesses.count_prefarmers
 * ============================================================================
 *
 * Demande du 11/11/2026 : une coopérative ne peut pré-enregistrer que 10
 * producteurs depuis le mobile, QUEL QUE SOIT LE DÉLÉGUÉ. Le compteur
 * count_prefarmers (10 par défaut) perd 1 par producteur créé ; à 0, la synchro
 * refuse les nouveaux.
 *
 * Vérifié ici :
 *  - une coopérative neuve a 10 places (défaut de la colonne) ;
 *  - le compteur baisse du nombre de producteurs CRÉÉS (pas des mises à jour) ;
 *  - au-delà, les premiers du lot sont créés, les suivants renvoyés dans
 *    « quota_exceeded », sans SMS ni trace farmer_syncs ;
 *  - les délégués d'une même coopérative partagent les places ;
 *  - GET farmers/pre-registrations renvoie le total et le restant de la
 *    coopérative du délégué connecté.
 */
class FarmerPreRegistrationQuotaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
    }

    private function cooperative(?int $places = null): Agribusiness
    {
        $dr = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $coop = Agribusiness::factory()->forDelegation($dr)->create();

        // Sans valeur, on laisse le défaut de la colonne (10) : c'est lui qu'on teste.
        if (!is_null($places)) {
            DB::table('agribusinesses')->where('id', $coop->id)->update(['count_prefarmers' => $places]);
        }

        return $coop;
    }

    private function places(Agribusiness $coop): int
    {
        return (int) DB::table('agribusinesses')->where('id', $coop->id)->value('count_prefarmers');
    }

    private function delegue(Agribusiness $coop): User
    {
        return User::factory()->coop($coop)->create(['departement' => 'Grand-Lahou']);
    }

    /**
     * Un numéro à 10 chiffres que personne n'a en base : la synchro écarte tout
     * numéro déjà porté par un autre producteur, et la base locale en contient.
     */
    private function numeroLibre(): string
    {
        do {
            $numero = '01' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
        } while (Farmer::where('phone', $numero)->orWhere('other_phone', $numero)->exists());

        return $numero;
    }

    /** $nombre producteurs tels que les envoie le mobile. */
    private function lot(int $nombre): array
    {
        return array_map(fn () => [
            'identifier' => 'TQ' . strtoupper(Str::random(9)),
            'lastname' => 'AMANI',
            'firstname' => 'KOUASSI',
            'phone' => $this->numeroLibre(),
            'residence' => 'Dokpodon',
        ], range(1, $nombre));
    }

    /** Ce que ferait le middleware auth:api : le délégué vient du jeton. */
    private function requete(User $user, string $methode, string $uri, array $donnees = []): Request
    {
        $requete = Request::create($uri, $methode, $donnees);
        $requete->setUserResolver(fn () => $user);

        return $requete;
    }

    private function synchroniser(User $user, array $producteurs): array
    {
        $reponse = (new FarmerController)->syncFarmer(
            $this->requete($user, 'POST', '/api/v1/farmers-synchronisation', ['farmers' => $producteurs])
        );
        $this->assertSame(200, $reponse->getStatusCode(), $reponse->getContent());

        return json_decode($reponse->getContent(), true);
    }

    private function quota(User $user): array
    {
        $reponse = (new FarmerController)->preRegistrationQuota(
            $this->requete($user, 'GET', '/api/v1/farmers/pre-registrations')
        );

        return [$reponse->getStatusCode(), json_decode($reponse->getContent(), true)];
    }

    // ------------------------------------------------------------------
    //  Synchro : décrément et refus
    // ------------------------------------------------------------------

    public function test_une_cooperative_neuve_a_10_places(): void
    {
        $this->assertSame(10, $this->places($this->cooperative()));
    }

    public function test_chaque_producteur_cree_consomme_une_place(): void
    {
        $coop = $this->cooperative();

        $json = $this->synchroniser($this->delegue($coop), $this->lot(3));

        $this->assertSame('success', $json['status']);
        $this->assertSame(3, $json['data']['created']);
        $this->assertSame(7, $json['data']['count_prefarmers']);
        $this->assertSame(7, $this->places($coop));
    }

    public function test_au_dela_des_places_les_premiers_sont_crees_et_les_suivants_refuses(): void
    {
        $coop = $this->cooperative(2);
        $lot = $this->lot(3);

        $json = $this->synchroniser($this->delegue($coop), $lot);

        $this->assertSame('partial_success', $json['status']);
        $this->assertStringContainsString('plus de place de pré-enregistrement', $json['message']);
        $this->assertSame(2, $json['data']['created']);
        $this->assertSame(1, $json['data']['quota_exceeded_count']);
        $this->assertSame($lot[2]['identifier'], $json['data']['quota_exceeded'][0]['identifier']);
        $this->assertSame(0, $json['data']['count_prefarmers']);
        $this->assertSame(0, $this->places($coop));

        $this->assertSame(2, Farmer::whereIn('id', [$lot[0]['identifier'], $lot[1]['identifier']])->count());
        $this->assertFalse(Farmer::where('id', $lot[2]['identifier'])->exists());
    }

    public function test_un_producteur_refuse_ne_recoit_ni_sms_ni_trace(): void
    {
        $coop = $this->cooperative(1);
        $lot = $this->lot(2);

        $this->synchroniser($this->delegue($coop), $lot);

        Bus::assertDispatchedTimes(SendSmsJob::class, 1);
        $this->assertTrue(DB::table('farmer_syncs')->where('farmer_id', $lot[0]['identifier'])->exists());
        $this->assertFalse(DB::table('farmer_syncs')->where('farmer_id', $lot[1]['identifier'])->exists());
    }

    public function test_une_cooperative_a_zero_ne_cree_plus_rien(): void
    {
        $coop = $this->cooperative(0);

        $json = $this->synchroniser($this->delegue($coop), $this->lot(1));

        $this->assertSame(0, $json['data']['created']);
        $this->assertSame(1, $json['data']['quota_exceeded_count']);
        $this->assertSame(0, $this->places($coop));
        Bus::assertNotDispatched(SendSmsJob::class);
    }

    public function test_les_delegues_d_une_meme_cooperative_partagent_les_places(): void
    {
        $coop = $this->cooperative();

        $premier = $this->synchroniser($this->delegue($coop), $this->lot(6));
        $second = $this->synchroniser($this->delegue($coop), $this->lot(6));

        $this->assertSame(6, $premier['data']['created']);
        $this->assertSame(4, $second['data']['created']);
        $this->assertSame(2, $second['data']['quota_exceeded_count']);
        $this->assertSame(0, $this->places($coop));
    }

    public function test_la_mise_a_jour_d_un_producteur_connu_ne_consomme_pas_de_place(): void
    {
        $coop = $this->cooperative(1);
        $delegue = $this->delegue($coop);
        $lot = $this->lot(1);
        $this->synchroniser($delegue, $lot);

        // Coopérative à 0 : le délégué corrige quand même la résidence.
        $correction = $lot[0];
        $correction['residence'] = 'Grand-Lahou';
        $json = $this->synchroniser($delegue, [$correction]);

        $this->assertSame(1, $json['data']['updated']);
        $this->assertSame(0, $json['data']['quota_exceeded_count']);
        $this->assertSame(0, $this->places($coop));
        $this->assertSame('Grand-Lahou', Farmer::find($lot[0]['identifier'])->residence);
    }

    public function test_la_place_d_une_autre_cooperative_n_est_pas_touchee(): void
    {
        $coop = $this->cooperative();
        $autre = $this->cooperative();

        $this->synchroniser($this->delegue($coop), $this->lot(4));

        $this->assertSame(6, $this->places($coop));
        $this->assertSame(10, $this->places($autre));
    }

    // ------------------------------------------------------------------
    //  GET farmers/pre-registrations
    // ------------------------------------------------------------------

    public function test_l_api_renvoie_le_total_et_le_restant_de_la_cooperative(): void
    {
        $coop = $this->cooperative();
        // 5 pré-enregistrés d'avant le quota : comptés dans le total, pas dans les places.
        Farmer::factory()->count(5)->create(['agribusiness_id' => $coop->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);
        // Un producteur avec carte : pas un pré-enregistré.
        Farmer::factory()->withCard()->create(['agribusiness_id' => $coop->id]);
        $delegue = $this->delegue($coop);
        $this->synchroniser($delegue, $this->lot(3));

        [$statut, $json] = $this->quota($delegue);

        $this->assertSame(200, $statut);
        $this->assertSame(8, $json['data']['total_prefarmers']);
        $this->assertSame(7, $json['data']['count_prefarmers']);
    }

    public function test_l_api_ne_compte_que_la_cooperative_du_delegue(): void
    {
        $coop = $this->cooperative();
        Farmer::factory()->count(4)->create([
            'agribusiness_id' => $this->cooperative()->id,
            'kyc' => Farmer::KYC_PRE_ENREGISTRE,
        ]);

        [, $json] = $this->quota($this->delegue($coop));

        $this->assertSame(0, $json['data']['total_prefarmers']);
        $this->assertSame(10, $json['data']['count_prefarmers']);
    }

    public function test_l_api_refuse_un_compte_sans_cooperative(): void
    {
        $user = User::factory()->create(['agribusiness_id' => null]);

        [$statut, $json] = $this->quota($user);

        $this->assertSame(400, $statut);
        $this->assertSame('error', $json['status']);
    }

    public function test_l_api_exige_un_jeton(): void
    {
        $this->getJson('/api/v1/farmers/pre-registrations')->assertStatus(401);
    }
}
