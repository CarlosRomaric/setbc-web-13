<?php

namespace Tests\Feature\Chargement;

use App\Jobs\StoreChargementJob;
use App\Models\Chargement;
use App\Models\ChargementItem;
use App\Models\Sealed;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * ============================================================================
 *  LE TPE TERMINE UN CHARGEMENT : LE STATUT EST ÉCRIT TOUT DE SUITE
 * ============================================================================
 *
 * POST /api/v1/demandes-chargements/store passait par StoreChargementJob (file
 * « chargement », 15 s d'attente) : le back-office affichait l'ancien statut tant
 * que la file ne tournait pas. Le statut est désormais posé pendant la requête
 * (ClotureChargement), à partir des sacs déjà en base depuis le scan.
 */
class ClotureChargementTest extends TestCase
{
    use DatabaseTransactions, DecorDepuisAchats;

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
    }

    public function test_le_statut_termine_est_ecrit_pendant_la_requete_sans_job(): void
    {
        Queue::fake();
        $this->acheter($this->delegueA, ['07242500000501' => 60, '07242500000502' => 62]);
        $chargement = $this->chargementScanne(['07242500000501', '07242500000502'], 'Démarré');

        $reponse = $this->terminer($chargement, ['07242500000501' => 70, '07242500000502' => 70]);

        $reponse->assertOk()->assertJsonPath('data.status', 'Terminé');
        Queue::assertNotPushed(StoreChargementJob::class);

        $chargement->refresh();
        $this->assertSame('Terminé', $chargement->status);
        // Poids relus en base (60 + 62), pas ceux envoyés par le TPE (70 + 70).
        $this->assertEquals(122.0, $chargement->load_quantity);
        $this->assertNotNull($chargement->end_chargement);
    }

    public function test_un_chargement_deja_termine_n_est_plus_modifie(): void
    {
        $this->acheter($this->delegueA, ['07242500000511' => 60, '07242500000512' => 60]);
        // Scellé présent : sans la garde « déjà Terminé », ce sac serait rattrapé.
        Sealed::create(['code' => '07242500000512', 'statut' => 'USED']);
        $chargement = $this->chargementScanne(['07242500000511'], 'Terminé');
        $chargement->update(['end_chargement' => '2026-11-01 10:00:00']);
        $avant = $chargement->fresh();

        // Relance du TPE, avec en plus un sac qui n'a jamais été scanné.
        $this->terminer($chargement, ['07242500000511' => 60, '07242500000512' => 60], 'En pause')->assertOk();

        $apres = $chargement->fresh();
        $this->assertSame('Terminé', $apres->status);
        $this->assertEquals($avant->load_quantity, $apres->load_quantity);
        $this->assertEquals($avant->end_chargement, $apres->end_chargement);
        $this->assertSame(['07242500000511'], $this->codesDuChargement($chargement));
    }

    public function test_un_sac_du_tpe_absent_de_la_base_est_rattrape_s_il_est_chargeable(): void
    {
        $this->acheter($this->delegueA, ['07242500000521' => 60, '07242500000522' => 65]);
        Sealed::create(['code' => '07242500000522', 'statut' => 'USED']);
        $chargement = $this->chargementScanne(['07242500000521'], 'Démarré');

        $this->terminer($chargement, ['07242500000521' => 60, '07242500000522' => 99])
            ->assertOk()
            ->assertJsonPath('data.sacs_rattrapes', ['07242500000522']);

        $this->assertSame(['07242500000521', '07242500000522'], $this->codesDuChargement($chargement));
        // Le sac rattrapé prend le poids de l'achat (65), pas celui du TPE (99).
        $this->assertEquals(125.0, $chargement->fresh()->load_quantity);
    }

    public function test_un_sac_d_un_autre_chargement_ou_d_une_autre_cooperative_est_ignore(): void
    {
        $this->acheter($this->delegueA, ['07242500000531' => 60, '07242500000532' => 60]);
        $this->acheter($this->delegueVoisin, ['07242500000533' => 60]);
        Sealed::create(['code' => '07242500000533', 'statut' => 'USED']);
        $autre = $this->chargementScanne(['07242500000532'], 'Terminé');
        $chargement = $this->chargementScanne(['07242500000531'], 'Démarré');

        $reponse = $this->terminer($chargement, ['07242500000531' => 60, '07242500000532' => 60, '07242500000533' => 60]);

        $reponse->assertOk();
        $ignores = $reponse->json('data.sacs_ignores');
        $this->assertSame([
            '07242500000532' => 'déjà dans le chargement ' . $autre->reference,
            '07242500000533' => 'n\'appartient à aucun achat de la coopérative pour ce produit',
        ], $ignores);
        $this->assertSame('Terminé', $chargement->fresh()->status);
        $this->assertSame(['07242500000531'], $this->codesDuChargement($chargement));
        $this->assertSame(['07242500000532'], $this->codesDuChargement($autre));
    }

    public function test_en_pause_pose_le_statut_sans_date_de_fin(): void
    {
        $this->acheter($this->delegueA, ['07242500000561' => 60]);
        $chargement = $this->chargementScanne(['07242500000561'], 'Démarré');

        $this->terminer($chargement, ['07242500000561' => 60], 'En pause')->assertOk();

        $chargement->refresh();
        $this->assertSame('En pause', $chargement->status);
        $this->assertEquals(60.0, $chargement->load_quantity);
        $this->assertNull($chargement->end_chargement);
    }

    public function test_un_sac_en_double_dans_la_liste_du_tpe_n_est_rattrape_qu_une_fois(): void
    {
        $this->acheter($this->delegueA, ['07242500000571' => 60, '07242500000572' => 65]);
        Sealed::create(['code' => '07242500000572', 'statut' => 'USED']);
        $chargement = $this->chargementScanne(['07242500000571'], 'Démarré');
        $items = $this->items($chargement, ['07242500000571' => 60, '07242500000572' => 65]);
        $items[] = $items[1];

        Passport::actingAs($this->compte('MAGASINIER', $this->coop));
        $this->postJson('/api/v1/demandes-chargements/store', ['status' => 'Terminé', 'items' => $items])
            ->assertOk()
            ->assertJsonPath('data.sacs_rattrapes', ['07242500000572']);

        $this->assertSame(2, ChargementItem::where('chargement_id', $chargement->id)->count());
        $this->assertEquals(125.0, $chargement->fresh()->load_quantity);
    }

    public function test_un_chargement_inconnu_rend_404(): void
    {
        Passport::actingAs($this->compte('MAGASINIER', $this->coop));

        $this->postJson('/api/v1/demandes-chargements/store', [
            'status' => 'Terminé',
            'items' => [[
                'chargement_id' => '00000000-0000-0000-0000-000000000000',
                'storage_id' => (string) $this->magasin->id,
                'code' => '07242500000541',
                'weight' => 60,
            ]],
        ])->assertNotFound();
    }

    public function test_un_ancien_job_encore_en_file_passe_par_la_meme_logique(): void
    {
        $this->acheter($this->delegueA, ['07242500000551' => 60]);
        $chargement = $this->chargementScanne(['07242500000551'], 'Démarré');
        $magasinier = ChargementItem::where('chargement_id', $chargement->id)->value('user_id');

        (new StoreChargementJob([
            'status' => 'Terminé',
            'user_id' => (string) $magasinier,
            'items' => $this->items($chargement, ['07242500000551' => 99]),
        ]))->handle(app(\App\Services\Chargement\ClotureChargement::class));

        $this->assertSame('Terminé', $chargement->fresh()->status);
        $this->assertEquals(60.0, $chargement->fresh()->load_quantity);
    }

    private function terminer(Chargement $chargement, array $sacs, string $statut = 'Terminé')
    {
        Passport::actingAs($this->compte('MAGASINIER', $this->coop));

        return $this->postJson('/api/v1/demandes-chargements/store', [
            'status' => $statut,
            'items' => $this->items($chargement, $sacs),
        ]);
    }

    private function items(Chargement $chargement, array $sacs): array
    {
        $items = [];
        foreach ($sacs as $code => $poids) {
            $items[] = [
                'chargement_id' => (string) $chargement->id,
                'storage_id' => (string) $this->magasin->id,
                'code' => (string) $code,
                'weight' => $poids,
            ];
        }

        return $items;
    }
}
