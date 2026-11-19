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
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ============================================================================
 *  LIMITE DE PRÉ-ENREGISTREMENT : config('cooperatives.prefarmer_limit')
 * ============================================================================
 *
 * Une coopérative ne peut pas avoir plus de « prefarmer_limit » (10) producteurs
 * pré-enregistrés (kyc '-2'), QUEL QUE SOIT LE DÉLÉGUÉ. Il n'y a plus de
 * compteur en base (agribusinesses.count_prefarmers est supprimée) : à chaque
 * synchro, on compte les pré-enregistrés de la coopérative ; total ≥ limite =
 * plus aucun nouveau.
 *
 * Vérifié ici :
 *  - la limite par défaut est 10 et la colonne count_prefarmers n'existe plus ;
 *  - au-delà, les premiers du lot sont créés, les suivants renvoyés dans
 *    « quota_exceeded », sans SMS ni trace farmer_syncs ;
 *  - une coopérative DÉJÀ à la limite (ou au-dessus) ne crée plus rien ;
 *  - un pré-enregistré qui passe au KYC libère une place ;
 *  - les délégués d'une même coopérative partagent les places ;
 *  - GET farmers/pre-registrations renvoie total, limite et restant.
 */
class FarmerPreRegistrationQuotaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake();
    }

    /** Fixe la limite pour CE test (config() est remis à zéro entre deux tests). */
    private function limite(int $limite): void
    {
        config(['cooperatives.prefarmer_limit' => $limite]);
    }

    private function cooperative(): Agribusiness
    {
        $dr = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);

        return Agribusiness::factory()->forDelegation($dr)->create();
    }

    /** Pré-enregistrés déjà en base pour la coopérative (ce que compte la synchro). */
    private function preEnregistres(Agribusiness $coop): int
    {
        return Farmer::where('agribusiness_id', $coop->id)->where('kyc', Farmer::KYC_PRE_ENREGISTRE)->count();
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
    //  Configuration
    // ------------------------------------------------------------------

    public function test_la_limite_par_defaut_est_10_et_la_colonne_n_existe_plus(): void
    {
        $this->assertSame(10, config('cooperatives.prefarmer_limit'));
        $this->assertFalse(Schema::hasColumn('agribusinesses', 'count_prefarmers'));
    }

    /**
     * Ce que devient COOPERATIVE_PREFARMER_LIMIT du .env une fois lu par
     * config/cooperatives.php. Une erreur de saisie au déploiement ne doit
     * jamais donner 0, qui bloquerait toutes les coopératives.
     */
    public function valeursEnv(): array
    {
        return [
            'vide' => ['', 10],
            'texte' => ['abc', 10],
            'négative' => ['-5', 10],
            'décimale' => ['12.5', 10],
            'valide' => ['15', 15],
            'zéro volontaire' => ['0', 0],
        ];
    }

    /** @dataProvider valeursEnv */
    public function test_une_valeur_env_invalide_retombe_sur_10(string $valeur, int $attendu): void
    {
        // env() lit putenv, $_ENV et $_SERVER : on pose la valeur partout,
        // on relit le fichier de config tel quel, puis on nettoie.
        putenv("COOPERATIVE_PREFARMER_LIMIT=$valeur");
        $_ENV['COOPERATIVE_PREFARMER_LIMIT'] = $_SERVER['COOPERATIVE_PREFARMER_LIMIT'] = $valeur;

        try {
            $config = require config_path('cooperatives.php');
            $this->assertSame($attendu, $config['prefarmer_limit']);
        } finally {
            putenv('COOPERATIVE_PREFARMER_LIMIT');
            unset($_ENV['COOPERATIVE_PREFARMER_LIMIT'], $_SERVER['COOPERATIVE_PREFARMER_LIMIT']);
        }
    }

    // ------------------------------------------------------------------
    //  Synchro : limite atteinte = refus
    // ------------------------------------------------------------------

    public function test_chaque_producteur_cree_rapproche_de_la_limite(): void
    {
        $coop = $this->cooperative();

        $json = $this->synchroniser($this->delegue($coop), $this->lot(3));

        $this->assertSame('success', $json['status']);
        $this->assertSame(3, $json['data']['created']);
        $this->assertSame(7, $json['data']['count_prefarmers']);
        $this->assertSame(3, $this->preEnregistres($coop));
    }

    public function test_au_dela_de_la_limite_les_premiers_sont_crees_et_les_suivants_refuses(): void
    {
        $this->limite(2);
        $coop = $this->cooperative();
        $lot = $this->lot(3);

        $json = $this->synchroniser($this->delegue($coop), $lot);

        $this->assertSame('partial_success', $json['status']);
        $this->assertStringContainsString('plus de place de pré-enregistrement', $json['message']);
        $this->assertSame(2, $json['data']['created']);
        $this->assertSame(1, $json['data']['quota_exceeded_count']);
        $this->assertSame($lot[2]['identifier'], $json['data']['quota_exceeded'][0]['identifier']);
        $this->assertSame(0, $json['data']['count_prefarmers']);

        $this->assertSame(2, Farmer::whereIn('id', [$lot[0]['identifier'], $lot[1]['identifier']])->count());
        $this->assertFalse(Farmer::where('id', $lot[2]['identifier'])->exists());
    }

    public function test_un_producteur_refuse_ne_recoit_ni_sms_ni_trace(): void
    {
        $this->limite(1);
        $coop = $this->cooperative();
        $lot = $this->lot(2);

        $this->synchroniser($this->delegue($coop), $lot);

        Bus::assertDispatchedTimes(SendSmsJob::class, 1);
        $this->assertTrue(DB::table('farmer_syncs')->where('farmer_id', $lot[0]['identifier'])->exists());
        $this->assertFalse(DB::table('farmer_syncs')->where('farmer_id', $lot[1]['identifier'])->exists());
    }

    public function test_une_cooperative_deja_a_la_limite_ne_cree_plus_rien(): void
    {
        // Le cas visé par la règle : total ≥ limite, y compris des pré-enregistrés
        // créés AVANT la mise en place de la limite.
        $coop = $this->cooperative();
        Farmer::factory()->count(10)->create(['agribusiness_id' => $coop->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);

        $json = $this->synchroniser($this->delegue($coop), $this->lot(1));

        $this->assertSame(0, $json['data']['created']);
        $this->assertSame(1, $json['data']['quota_exceeded_count']);
        $this->assertSame(0, $json['data']['count_prefarmers']);
        $this->assertSame(10, $this->preEnregistres($coop));
        Bus::assertNotDispatched(SendSmsJob::class);
    }

    public function test_une_cooperative_au_dessus_de_la_limite_a_zero_place(): void
    {
        $coop = $this->cooperative();
        Farmer::factory()->count(12)->create(['agribusiness_id' => $coop->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);

        $json = $this->synchroniser($this->delegue($coop), $this->lot(1));

        $this->assertSame(0, $json['data']['created']);
        // Jamais négatif, même quand le total dépasse la limite.
        $this->assertSame(0, $json['data']['count_prefarmers']);
    }

    public function test_un_pre_enregistre_qui_passe_au_kyc_libere_une_place(): void
    {
        $this->limite(1);
        $coop = $this->cooperative();
        $delegue = $this->delegue($coop);
        $premier = $this->lot(1);
        $this->synchroniser($delegue, $premier);

        // Le producteur fait son KYC : il n'est plus pré-enregistré.
        Farmer::where('id', $premier[0]['identifier'])->update(['kyc' => '1']);

        $json = $this->synchroniser($delegue, $this->lot(1));

        $this->assertSame(1, $json['data']['created']);
        $this->assertSame(0, $json['data']['count_prefarmers']);
    }

    public function test_les_delegues_d_une_meme_cooperative_partagent_les_places(): void
    {
        $coop = $this->cooperative();

        $premier = $this->synchroniser($this->delegue($coop), $this->lot(6));
        $second = $this->synchroniser($this->delegue($coop), $this->lot(6));

        $this->assertSame(6, $premier['data']['created']);
        $this->assertSame(4, $second['data']['created']);
        $this->assertSame(2, $second['data']['quota_exceeded_count']);
        $this->assertSame(10, $this->preEnregistres($coop));
    }

    public function test_la_mise_a_jour_d_un_producteur_connu_passe_meme_a_la_limite(): void
    {
        $this->limite(1);
        $coop = $this->cooperative();
        $delegue = $this->delegue($coop);
        $lot = $this->lot(1);
        $this->synchroniser($delegue, $lot);

        // Coopérative à la limite : le délégué corrige quand même la résidence.
        $correction = $lot[0];
        $correction['residence'] = 'Grand-Lahou';
        $json = $this->synchroniser($delegue, [$correction]);

        $this->assertSame(1, $json['data']['updated']);
        $this->assertSame(0, $json['data']['quota_exceeded_count']);
        $this->assertSame('Grand-Lahou', Farmer::find($lot[0]['identifier'])->residence);
    }

    public function test_les_pre_enregistres_d_une_autre_cooperative_ne_comptent_pas(): void
    {
        $coop = $this->cooperative();
        Farmer::factory()->count(10)->create([
            'agribusiness_id' => $this->cooperative()->id,
            'kyc' => Farmer::KYC_PRE_ENREGISTRE,
        ]);

        $json = $this->synchroniser($this->delegue($coop), $this->lot(4));

        $this->assertSame(4, $json['data']['created']);
        $this->assertSame(6, $json['data']['count_prefarmers']);
    }

    // ------------------------------------------------------------------
    //  GET farmers/pre-registrations
    // ------------------------------------------------------------------

    public function test_l_api_renvoie_le_total_la_limite_et_le_restant(): void
    {
        $coop = $this->cooperative();
        // 5 pré-enregistrés d'avant : ils comptent dans le total ET dans la limite.
        Farmer::factory()->count(5)->create(['agribusiness_id' => $coop->id, 'kyc' => Farmer::KYC_PRE_ENREGISTRE]);
        // Un producteur avec carte : pas un pré-enregistré.
        Farmer::factory()->withCard()->create(['agribusiness_id' => $coop->id]);
        $delegue = $this->delegue($coop);
        $this->synchroniser($delegue, $this->lot(3));

        [$statut, $json] = $this->quota($delegue);

        $this->assertSame(200, $statut);
        $this->assertSame(8, $json['data']['total_prefarmers']);
        $this->assertSame(10, $json['data']['limit_prefarmers']);
        $this->assertSame(2, $json['data']['count_prefarmers']);
    }

    public function test_l_api_suit_la_limite_configuree(): void
    {
        $this->limite(25);
        $coop = $this->cooperative();

        [, $json] = $this->quota($this->delegue($coop));

        $this->assertSame(25, $json['data']['limit_prefarmers']);
        $this->assertSame(25, $json['data']['count_prefarmers']);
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

    public function test_un_producteur_refuse_pour_la_limite_est_retenu_pour_son_achat(): void
    {
        $this->limite(1);
        $coop = $this->cooperative();
        $delegue = $this->delegue($coop);
        $lot = $this->lot(2);

        $this->synchroniser($delegue, $lot);

        // Refusé à la création...
        $this->assertFalse(Farmer::where('id', $lot[1]['identifier'])->exists());

        // ...mais créé dès que son achat arrive, malgré la limite atteinte.
        $farmer = app(\App\Services\Farmer\PreEnregistrementsEnAttente::class)
            ->creerPourAchat($lot[1]['identifier'], $delegue);

        $this->assertNotNull($farmer);
        $this->assertSame($lot[1]['phone'], trim((string) $farmer->phone));
        $this->assertSame((string) $coop->id, trim((string) $farmer->agribusiness_id));
        $this->assertSame(2, $this->preEnregistres($coop));

        // Une seule fois : la fiche retenue est consommée.
        $this->assertNull(app(\App\Services\Farmer\PreEnregistrementsEnAttente::class)
            ->creerPourAchat($lot[1]['identifier'], $delegue));
    }

    public function test_un_producteur_cree_normalement_n_est_pas_retenu(): void
    {
        $this->limite(5);
        $coop = $this->cooperative();
        $delegue = $this->delegue($coop);
        $lot = $this->lot(1);

        $this->synchroniser($delegue, $lot);

        $this->assertNull(app(\App\Services\Farmer\PreEnregistrementsEnAttente::class)
            ->creerPourAchat($lot[0]['identifier'], $delegue));
    }
}
