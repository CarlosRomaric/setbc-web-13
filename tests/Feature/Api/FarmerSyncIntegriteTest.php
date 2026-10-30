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
use Tests\TestCase;

/**
 * ============================================================================
 *  farmers-synchronisation : INTÉGRITÉ DE LA SYNCHRO DES PRÉ-ENREGISTRÉS
 * ============================================================================
 *
 * L'application mobile envoie un LOT de producteurs pré-enregistrés par un
 * délégué. Chaque test ci-dessous correspond à un défaut relevé en revue :
 *
 *  - C1 : le délégué était lu dans le corps de la requête (user_id), pas dans
 *         le jeton. N'importe quel délégué pouvait écrire au nom d'un autre.
 *  - C2 : une mise à jour écrasait la coopérative du producteur et remettait
 *         son KYC à « pré-enregistré » (-2).
 *  - C3 : un producteur déjà connu, re-synchronisé avec le même numéro, était
 *         pris pour un doublon de LUI-MÊME : la mise à jour n'arrivait jamais.
 *  - C4 : la 2e mise à jour du même producteur par le même délégué violait
 *         l'index unique de farmer_syncs et annulait tout le lot.
 *  - C5 : birthday / birth_place absents → erreur PHP → tout le lot annulé.
 *  - C6 : le texte du SMS avait perdu ses accents (« a �t� effectu� »).
 *  - I1 : SQL Server refuse une requête de plus de 2100 paramètres.
 *  - I2 : le même identifiant deux fois dans un lot → violation de clé.
 *
 * Le contrôleur est appelé directement (comme FarmerSyncDelegationTest) :
 * on fournit nous-mêmes l'utilisateur « connecté » via setUserResolver,
 * c'est ce que ferait le middleware auth:api avec le jeton Passport.
 */
class FarmerSyncIntegriteTest extends TestCase
{
    use DatabaseTransactions;

    private Agribusiness $coop;
    private User $delegue;

    protected function setUp(): void
    {
        parent::setUp();

        // Bus::fake() intercepte les SendSmsJob : aucun SMS réel ne part,
        // et on peut vérifier ce qui AURAIT été envoyé.
        Bus::fake();

        $dr = Delegation::factory()->create(['identifier' => '02', 'delegation_name' => 'ABIDJAN']);
        $this->coop = Agribusiness::factory()->forDelegation($dr)->create();
        $this->delegue = User::factory()->coop($this->coop)->create(['departement' => 'Grand-Lahou']);
    }

    /** Un producteur bien formé, à surcharger au besoin. */
    private function producteur(array $surcharge = []): array
    {
        return array_merge([
            'identifier' => '10U29Z99133',
            'lastname' => 'AMANI',
            'firstname' => 'KOUASSI',
            'phone' => '0172968355',
            'residence' => 'Dokpodon',
            'birthday' => '1970-01-01',
            'birth_place' => 'Dokpodon',
        ], $surcharge);
    }

    /**
     * Construit la requête du mobile. $connecte = l'utilisateur du jeton ;
     * $userIdEnvoye = ce que le mobile met dans le champ user_id.
     */
    private function synchroniser(array $farmers, ?User $connecte = null, ?string $userIdEnvoye = null)
    {
        $connecte = $connecte ?? $this->delegue;

        $requete = Request::create('/api/v1/farmers-synchronisation', 'POST', [
            'user_id' => $userIdEnvoye ?? (string) $connecte->id,
            'farmers' => $farmers,
        ]);
        $requete->setUserResolver(fn () => $connecte);

        return (new FarmerController)->syncFarmer($requete);
    }

    private function idDe(string $identifier): string
    {
        return (string) Farmer::where('identifier', $identifier)->value('id');
    }

    // ---------------------------------------------------------------- C1
    public function test_un_delegue_ne_peut_pas_synchroniser_au_nom_d_un_autre(): void
    {
        $autreCoop = Agribusiness::factory()->forDelegation(Delegation::first())->create();
        $autreDelegue = User::factory()->coop($autreCoop)->create(['departement' => 'Soubré']);

        // Connecté comme $this->delegue, mais user_id désigne l'autre délégué.
        $reponse = $this->synchroniser([$this->producteur()], $this->delegue, (string) $autreDelegue->id);

        $this->assertSame(403, $reponse->getStatusCode());
        $this->assertNull(Farmer::where('identifier', '10U29Z99133')->first());
    }

    // ---------------------------------------------------------------- C3
    public function test_un_producteur_connu_resynchronise_avec_son_numero_est_mis_a_jour(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->create([
            'identifier' => '10U29Z99133',
            'phone' => '0172968355',
            'lastname' => 'AMANY', // faute de frappe corrigée sur le mobile
        ]);

        $reponse = $this->synchroniser([$this->producteur(['lastname' => 'AMANI'])]);
        $data = $reponse->getData(true)['data'];

        $this->assertSame(200, $reponse->getStatusCode(), $reponse->getContent());
        $this->assertSame(1, $data['updated']);
        $this->assertSame(0, $data['duplicates_count'], 'Le producteur ne doit pas être son propre doublon.');
        $this->assertSame('AMANI', Farmer::where('identifier', '10U29Z99133')->value('lastname'));
    }

    // ---------------------------------------------------------------- C4
    public function test_deux_mises_a_jour_successives_ne_cassent_pas_le_lot(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->create(['identifier' => '10U29Z99133', 'phone' => '0172968355']);

        $premiere = $this->synchroniser([$this->producteur(['residence' => 'Grand-Lahou'])]);
        $seconde = $this->synchroniser([$this->producteur(['residence' => 'Fresco'])]);

        $this->assertSame(200, $premiere->getStatusCode(), $premiere->getContent());
        $this->assertSame(200, $seconde->getStatusCode(), $seconde->getContent());
        $this->assertSame('Fresco', Farmer::where('identifier', '10U29Z99133')->value('residence'));
        // Une seule ligne de trace « updated » : la 2e a rafraîchi la 1re.
        $this->assertSame(1, DB::table('farmer_syncs')
            ->where('farmer_id', $this->idDe('10U29Z99133'))
            ->where('action', 'updated')
            ->count());
    }

    // ---------------------------------------------------------------- C2
    public function test_un_producteur_d_une_autre_cooperative_n_est_pas_reaffecte(): void
    {
        $autreCoop = Agribusiness::factory()->forDelegation(Delegation::first())->create();
        Farmer::factory()->forAgribusiness($autreCoop)->create([
            'identifier' => '10U29Z99133',
            'phone' => '0172968355',
            'lastname' => 'ORIGINAL',
        ]);

        $reponse = $this->synchroniser([$this->producteur(['lastname' => 'PIRATE'])]);
        $corps = $reponse->getData(true);

        $farmer = Farmer::where('identifier', '10U29Z99133')->first();
        $this->assertSame((string) $autreCoop->id, (string) $farmer->agribusiness_id);
        $this->assertSame('ORIGINAL', $farmer->lastname);
        $this->assertSame(0, $corps['data']['updated']);
        $this->assertSame(1, $corps['data']['conflicts_count']);
        $this->assertSame('partial_success', $corps['status']);
    }

    // ---------------------------------------------------------------- C2
    public function test_la_mise_a_jour_conserve_le_kyc_du_producteur(): void
    {
        Farmer::factory()->forAgribusiness($this->coop)->withCard()->create([
            'identifier' => '10U29Z99133',
            'phone' => '0172968355',
        ]);

        $this->synchroniser([$this->producteur()]);

        $this->assertSame('1', (string) Farmer::where('identifier', '10U29Z99133')->value('kyc'));
    }

    // ---------------------------------------------------------------- C5
    public function test_un_producteur_sans_date_de_naissance_n_annule_pas_le_lot(): void
    {
        $sansDate = $this->producteur(['identifier' => 'SANSDATE01', 'phone' => '0700000001']);
        unset($sansDate['birthday'], $sansDate['birth_place']);

        $reponse = $this->synchroniser([
            $sansDate,
            $this->producteur(['identifier' => 'AVECDATE01', 'phone' => '0700000002']),
        ]);

        $this->assertSame(200, $reponse->getStatusCode(), $reponse->getContent());
        $this->assertNotNull(Farmer::where('identifier', 'SANSDATE01')->first());
        $this->assertNotNull(Farmer::where('identifier', 'AVECDATE01')->first());
    }

    // ---------------------------------------------------------------- I2
    public function test_un_identifiant_repete_dans_le_lot_est_rejete_sans_tout_annuler(): void
    {
        $reponse = $this->synchroniser([
            $this->producteur(['phone' => '0700000001']),
            $this->producteur(['phone' => '0700000002']), // même identifier
        ]);
        $data = $reponse->getData(true)['data'];

        $this->assertSame(200, $reponse->getStatusCode(), $reponse->getContent());
        $this->assertSame(1, $data['created']);
        $this->assertSame(1, $data['invalid_count']);
        $this->assertSame('0700000001', Farmer::where('identifier', '10U29Z99133')->value('phone'));
    }

    // ---------------------------------------------------------------- C6
    public function test_le_sms_d_enregistrement_garde_ses_accents(): void
    {
        $this->synchroniser([$this->producteur()]);

        Bus::assertDispatched(SendSmsJob::class, function (SendSmsJob $job) {
            // Le caractère U+FFFD « � » trahit un accent perdu dans le code source.
            return str_contains($job->content, 'votre enregistrement a été effectué avec succès')
                && !str_contains($job->content, "\u{FFFD}");
        });
    }

    // ---------------------------------------------------------------- I1
    /**
     * On teste la CAUSE (le nombre de paramètres envoyés au moteur), pas le
     * symptôme : MySQL accepte 2400 paramètres sans broncher, seul SQL Server
     * (QA/PROD) refuse au-delà de 2100. Un test « la synchro réussit » serait
     * donc vert en local et rouge en recette.
     */
    public function test_aucune_requete_ne_depasse_la_limite_sql_server_de_2100_parametres(): void
    {
        $lot = [];
        for ($i = 0; $i < 600; $i++) {
            $lot[] = $this->producteur([
                'identifier' => sprintf('LOT%07d', $i),
                'phone' => sprintf('07%08d', $i),
                'other_phone' => sprintf('05%08d', $i),
            ]);
        }

        $maxParametres = 0;
        DB::listen(function ($query) use (&$maxParametres) {
            $maxParametres = max($maxParametres, count($query->bindings));
        });

        $reponse = $this->synchroniser($lot);

        $this->assertSame(200, $reponse->getStatusCode(), $reponse->getContent());
        $this->assertLessThanOrEqual(2100, $maxParametres);
    }
}
