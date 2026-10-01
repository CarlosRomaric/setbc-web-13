<?php

namespace Tests\Feature\Chargement;

use App\Mail\RetraitScellesMail;
use App\Models\Chargement;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Sealed;
use App\Models\SealedRemoval;
use App\Models\User;
use App\Observers\PurchaseItemObserver;
use App\Services\Chargement\RetraitScelles;
use DomainException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use InvalidArgumentException;
use ReflectionMethod;
use Tests\TestCase;

/**
 * ============================================================================
 *  RETRAIT DE SCELLÉS — LE SERVICE
 * ============================================================================
 *
 * Deux modes, et pour chacun : ce qui est écrit, ce qui ne l'est PAS, et ce qui
 * est refusé.
 *
 *   « chargement » : la ligne de chargement part, load_quantity suit, l'achat et
 *                    le statut du scellé ne bougent pas ;
 *   « achat »      : la ligne d'achat part aussi ; l'achat est recalculé, ou
 *                    supprimé s'il n'a plus de sac ; le scellé repasse NO USED.
 *
 * Redis local est requis (clés chrg:, achats:, hash:), comme pour les tests du
 * scan.
 */
class RetraitScellesTest extends TestCase
{
    use DatabaseTransactions;
    use DecorDepuisAchats;

    private RetraitScelles $service;
    private User $developpeur;
    private array $clesRedis = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->monterLeDecor();
        Mail::fake();
        config(['emails.local' => ['equipe@push.test']]);

        $this->service = app(RetraitScelles::class);
        $this->developpeur = User::factory()->create(['email' => 'dev@push.test'])->fresh();
    }

    protected function tearDown(): void
    {
        foreach ($this->clesRedis as $cle) {
            Redis::del($cle);
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------------------
    //  MODE « CHARGEMENT »
    // ------------------------------------------------------------------------

    public function test_retirer_du_chargement_supprime_les_lignes_et_recale_le_poids(): void
    {
        $achat = $this->acheter($this->delegueA, ['07242500000001' => 60, '07242500000002' => 55, '07242500000003' => 50]);
        $chargement = $this->chargementScanne(['07242500000001', '07242500000002', '07242500000003']);
        $this->cacheDuTerminal($chargement, ['07242500000001', '07242500000002', '07242500000003']);

        $resultat = $this->service->executer(
            ['07242500000001', ' 07242500000002'],   // l'espace de tête du fichier du support
            RetraitScelles::MODE_CHARGEMENT,
            (string) $chargement->id,
            'Camion parti sans ces deux sacs (mail du support).',
            $this->developpeur,
            2
        );

        // Le chargement : une seule ligne reste, et load_quantity suit.
        $this->assertSame(['07242500000003'], $this->codesDuChargement($chargement));
        $this->assertEquals(50, $chargement->fresh()->load_quantity);
        $this->assertSame(3, $resultat['analyse']['chargements'][0]['sacs_avant']);
        $this->assertSame(1, $resultat['analyse']['chargements'][0]['sacs_apres']);
        $this->assertEquals(115, $resultat['analyse']['resume']['poids']);

        // L'achat n'est PAS touché, et le scellé reste USED : il est toujours acheté.
        $this->assertSame(3, PurchaseItem::where('purchase_id', $achat->id)->count());
        $this->assertSame('USED', Sealed::where('code', '07242500000001')->value('statut'));

        // Le terminal relit Redis avant la base : les deux codes doivent en sortir.
        $this->assertTrue($resultat['redis']['ok']);
        $this->assertSame(['07242500000003'], Redis::zrange('chrg:' . $chargement->reference, 0, -1));
    }

    public function test_l_operation_est_journalisee_avec_les_lignes_d_origine(): void
    {
        $this->acheter($this->delegueA, ['07242500000011' => 60]);
        $chargement = $this->chargementScanne(['07242500000011']);

        $resultat = $this->service->executer(
            ['07242500000011'], RetraitScelles::MODE_CHARGEMENT, null,
            'Sac resté au magasin, demande du support.', $this->developpeur
        );

        $journal = SealedRemoval::findOrFail($resultat['retrait_id']);
        $this->assertSame('chargement', $journal->mode);
        $this->assertSame((string) $this->developpeur->id, (string) $journal->user_id);
        $this->assertSame(1, (int) $journal->sealeds_count);
        $this->assertEquals(60, $journal->weight);
        $this->assertSame($chargement->reference, $journal->chargement_references);
        $this->assertStringContainsString('demande du support', $journal->reason);
        $this->assertTrue((bool) $journal->redis_cleaned);
        $this->assertTrue((bool) $journal->mail_sent);

        // Le snapshot porte la ligne supprimée : c'est ce qui permet de la remettre.
        $snapshot = $journal->snapshotData();
        $this->assertCount(1, $snapshot['chargement_items']);
        $this->assertEquals(60, $snapshot['chargement_items'][0]['weight']);
        $this->assertSame((string) $chargement->id, (string) $snapshot['chargement_items'][0]['chargement_id']);
    }

    public function test_un_mail_de_confirmation_part_vers_la_liste_push_et_l_auteur(): void
    {
        $this->acheter($this->delegueA, ['07242500000021' => 60]);
        $this->chargementScanne(['07242500000021']);

        $resultat = $this->service->executer(
            ['07242500000021'], RetraitScelles::MODE_CHARGEMENT, null,
            'Sac resté au magasin, demande du support.', $this->developpeur
        );

        $this->assertTrue($resultat['mail']['ok']);
        Mail::assertSent(RetraitScellesMail::class, function (RetraitScellesMail $mail) {
            return $mail->hasTo('equipe@push.test') && $mail->hasTo('dev@push.test');
        });
    }

    public function test_les_codes_refuses_n_empechent_pas_les_autres(): void
    {
        $this->acheter($this->delegueA, [
            '07242500000031' => 60,   // dans le chargement visé
            '07242500000032' => 55,   // dans un AUTRE chargement
            '07242500000033' => 50,   // acheté, jamais chargé
        ]);
        $chargement = $this->chargementScanne(['07242500000031']);
        $autre = $this->chargementScanne(['07242500000032'], 'En pause');

        $analyse = $this->service->analyser(
            ['07242500000031', '07242500000032', '07242500000033', '07249999999999'],
            RetraitScelles::MODE_CHARGEMENT,
            (string) $chargement->id
        );

        $etats = array_column($analyse['lignes'], 'etat', 'code');
        $motifs = array_column($analyse['lignes'], 'motif', 'code');

        $this->assertSame('ok', $etats['07242500000031']);
        $this->assertSame('bloque', $etats['07242500000032']);
        $this->assertStringContainsString($autre->reference, $motifs['07242500000032']);
        $this->assertSame('bloque', $etats['07242500000033']);
        $this->assertStringContainsString("pas dans le chargement sélectionné", $motifs['07242500000033']);
        $this->assertSame('bloque', $etats['07249999999999']);
        $this->assertStringContainsString('introuvable', $motifs['07249999999999']);
        $this->assertSame(['demandes' => 4, 'ok' => 1, 'bloques' => 3], array_intersect_key($analyse['resume'], ['demandes' => 1, 'ok' => 1, 'bloques' => 1]));

        // L'analyse n'écrit rien.
        $this->assertCount(1, $this->codesDuChargement($chargement));
        $this->assertSame(0, SealedRemoval::count());
    }

    public function test_un_chargement_termine_est_signale(): void
    {
        $this->acheter($this->delegueA, ['07242500000041' => 60]);
        $chargement = $this->chargementScanne(['07242500000041'], 'Terminé');

        $analyse = $this->service->analyser(['07242500000041'], RetraitScelles::MODE_CHARGEMENT);

        $this->assertCount(1, $analyse['avertissements']);
        $this->assertStringContainsString($chargement->reference, $analyse['avertissements'][0]);
        $this->assertStringContainsString('SYDORE', $analyse['avertissements'][0]);
    }

    // ------------------------------------------------------------------------
    //  MODE « ACHAT »
    // ------------------------------------------------------------------------

    public function test_supprimer_de_l_achat_recalcule_l_achat_conserve(): void
    {
        $achat = $this->achatEnEspeces(['07242500000051' => 60, '07242500000052' => 40], 1000);
        $chargement = $this->chargementScanne(['07242500000051', '07242500000052']);
        $this->receptionner($achat);

        $resultat = $this->service->executer(
            ['07242500000051'], RetraitScelles::MODE_ACHAT, (string) $chargement->id,
            'Sac saisi par erreur, à retirer de l\'achat.', $this->developpeur, 1
        );

        // La ligne d'achat et sa ligne de réception sont parties, pas l'autre sac.
        $this->assertSame(['07242500000052'], PurchaseItem::where('purchase_id', $achat->id)->pluck('code')->all());
        $this->assertSame(1, DB::table('verified_purchase_items')->where('code', '07242500000052')->count());
        $this->assertSame(0, DB::table('verified_purchase_items')->where('code', '07242500000051')->count());

        // L'achat suit : poids, part espèces (− 60 kg × 1 000), et hash.
        $apres = DB::table('purchases')->where('id', $achat->id)->first();
        $this->assertEquals(40, $apres->total_weight);
        $this->assertEquals(40000, $apres->cash_amount);
        $this->assertSame($this->hashSelonLObservateur($achat), $apres->hash);

        // Le chargement aussi, et le scellé redevient utilisable.
        $this->assertSame(['07242500000052'], $this->codesDuChargement($chargement));
        $this->assertEquals(40, $chargement->fresh()->load_quantity);
        $this->assertSame('NO USED', Sealed::where('code', '07242500000051')->value('statut'));
        $this->assertSame('USED', Sealed::where('code', '07242500000052')->value('statut'));

        $this->assertSame(0, $resultat['analyse']['resume']['achats_supprimes']);
    }

    public function test_un_achat_sans_sac_restant_est_supprime_avec_sa_reception(): void
    {
        $achat = $this->achatEnEspeces(['07242500000061' => 60, '07242500000062' => 40], 1000);
        $chargement = $this->chargementScanne(['07242500000061', '07242500000062']);
        $this->receptionner($achat);

        $cles = ['achats:' . $achat->id, 'hash:abcd1234'];
        DB::table('purchases')->where('id', $achat->id)->update(['hash' => 'abcd1234']);
        foreach ($cles as $cle) {
            Redis::set($cle, 'x');
            $this->clesRedis[] = $cle;
        }

        $resultat = $this->service->executer(
            ['07242500000061', '07242500000062'], RetraitScelles::MODE_ACHAT, null,
            'Achat saisi avec un mauvais poids, à ressaisir.', $this->developpeur, 2
        );

        $this->assertNull(Purchase::find($achat->id));
        $this->assertSame(0, PurchaseItem::where('purchase_id', $achat->id)->count());
        $this->assertSame(0, DB::table('verified_purchases')->where('purchase_id', $achat->id)->count());
        $this->assertSame([], $this->codesDuChargement($chargement));
        $this->assertEquals(0, $chargement->fresh()->load_quantity);
        $this->assertSame(['NO USED'], Sealed::whereIn('code', ['07242500000061', '07242500000062'])->pluck('statut')->unique()->values()->all());

        $this->assertSame(1, $resultat['analyse']['resume']['achats_supprimes']);
        $this->assertSame(1, (int) SealedRemoval::findOrFail($resultat['retrait_id'])->purchases_deleted);

        // Sans ces deux clés, la ressaisie à l'identique répondrait 429.
        $this->assertSame(0, (int) Redis::exists($cles[0]));
        $this->assertSame(0, (int) Redis::exists($cles[1]));

        // Le snapshot garde l'achat et ses sacs.
        $snapshot = SealedRemoval::findOrFail($resultat['retrait_id'])->snapshotData();
        $this->assertCount(1, $snapshot['purchases']);
        $this->assertCount(2, $snapshot['purchase_items']);
    }

    public function test_un_scelle_jamais_charge_peut_etre_supprime_de_son_achat(): void
    {
        $achat = $this->achatEnEspeces(['07242500000071' => 60, '07242500000072' => 40], 1000);
        Sealed::create(['code' => '07242500000071', 'statut' => 'USED']);

        $this->service->executer(
            ['07242500000071'], RetraitScelles::MODE_ACHAT, null,
            'Sac saisi par erreur, jamais chargé.', $this->developpeur, 1
        );

        $this->assertSame(['07242500000072'], PurchaseItem::where('purchase_id', $achat->id)->pluck('code')->all());
        $this->assertSame('NO USED', Sealed::where('code', '07242500000071')->value('statut'));
    }

    public function test_le_mode_achat_refuse_ce_qu_il_ne_sait_pas_defaire(): void
    {
        // Payé par carte Push : l'argent ne serait pas repris.
        $this->acheter($this->delegueA, ['07242500000081' => 60], ['amount_push' => 60000]);
        // Payé par Mobile Money.
        $this->acheter($this->delegueA, ['07242500000082' => 60], ['deposit_amount' => 60000, 'gateway' => 'MOBILE_MONEY']);
        // Le même code dans deux achats : lequel supprimer ?
        $this->achatEnEspeces(['07242500000083' => 60], 1000);
        $this->achatEnEspeces(['07242500000083' => 55], 1000);
        // Lié à un dépôt-vente.
        $depotVente = $this->achatEnEspeces(['07242500000084' => 60], 1000);
        DB::table('depotventes')->insert([
            'id' => (string) Str::uuid(),
            'agribusiness_id' => (string) $this->coop->id,
            'farmer_id' => (string) $depotVente->farmer_id,
            'purchase_id' => (string) $depotVente->id,
            'due_date' => now()->addMonth()->format('Y-m-d'),
        ]);

        $analyse = $this->service->analyser(
            ['07242500000081', '07242500000082', '07242500000083', '07242500000084'],
            RetraitScelles::MODE_ACHAT
        );
        $motifs = array_column($analyse['lignes'], 'motif', 'code');

        $this->assertSame(0, $analyse['resume']['ok']);
        $this->assertStringContainsString('carte Push ou Mobile Money', $motifs['07242500000081']);
        $this->assertStringContainsString('carte Push ou Mobile Money', $motifs['07242500000082']);
        $this->assertStringContainsString('2 achats', $motifs['07242500000083']);
        $this->assertStringContainsString('dépôt-vente', $motifs['07242500000084']);

        // Et rien à exécuter : l'opération s'arrête sans écrire.
        $this->expectException(DomainException::class);
        $this->service->executer(
            ['07242500000081'], RetraitScelles::MODE_ACHAT, null,
            'Tentative sur un achat payé par carte.', $this->developpeur
        );
    }

    // ------------------------------------------------------------------------
    //  GARDE-FOUS
    // ------------------------------------------------------------------------

    public function test_rien_n_est_ecrit_si_l_etat_a_change_depuis_l_apercu(): void
    {
        $this->acheter($this->delegueA, ['07242500000091' => 60, '07242500000092' => 55]);
        $chargement = $this->chargementScanne(['07242500000091', '07242500000092']);

        try {
            // L'aperçu annonçait 3 scellés traitables ; il n'y en a que 2.
            $this->service->executer(
                ['07242500000091', '07242500000092'], RetraitScelles::MODE_CHARGEMENT, (string) $chargement->id,
                'Camion parti sans ces sacs.', $this->developpeur, 3
            );
            $this->fail('Une exception était attendue.');
        } catch (DomainException $e) {
            $this->assertStringContainsString("Relancez l'analyse", $e->getMessage());
        }

        $this->assertCount(2, $this->codesDuChargement($chargement));
        $this->assertSame(0, SealedRemoval::count());
        Mail::assertNothingSent();
    }

    public function test_le_motif_est_obligatoire(): void
    {
        $this->acheter($this->delegueA, ['07242500000101' => 60]);
        $chargement = $this->chargementScanne(['07242500000101']);

        try {
            $this->service->executer(['07242500000101'], RetraitScelles::MODE_CHARGEMENT, null, '  court  ', $this->developpeur);
            $this->fail('Une exception était attendue.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('motif', $e->getMessage());
        }

        $this->assertCount(1, $this->codesDuChargement($chargement));
    }

    public function test_normaliser_retire_les_espaces_les_doublons_et_les_valeurs_etrangeres(): void
    {
        $resultat = $this->service->normaliser([' 10242500105067', "10242500105067\n", '0624 2500 230929', '', null, 'Nom du planteur !', ['x']]);

        $this->assertSame(['10242500105067', '06242500230929'], $resultat['codes']);
        $this->assertSame(['Nomduplanteur!'], $resultat['rejetes']);
    }

    // ------------------------------------------------------------------------

    /** Un achat réglé en espèces, dont chaque sac vaut poids × prix. */
    private function achatEnEspeces(array $sacs, int $prix): Purchase
    {
        $achat = $this->acheter($this->delegueA, $sacs, [
            'amount_push' => 0,
            'cash_amount' => array_sum($sacs) * $prix,
            'total_weight' => array_sum($sacs),
        ]);

        foreach ($sacs as $code => $poids) {
            PurchaseItem::where('purchase_id', $achat->id)->where('code', (string) $code)->update(['amount' => $poids * $prix]);
        }

        return $achat;
    }

    /** La réception magasin d'un achat : une ligne par sac. */
    private function receptionner(Purchase $achat): void
    {
        $reception = (string) Str::uuid();
        DB::table('verified_purchases')->insert([
            'id' => $reception,
            'reference' => 'REP-' . substr($reception, 0, 6),
            'storage_id' => (string) $this->magasin->id,
            'purchase_id' => (string) $achat->id,
            'user_id' => (string) $this->delegueA->id,
        ]);

        foreach (PurchaseItem::where('purchase_id', $achat->id)->get() as $item) {
            DB::table('verified_purchase_items')->insert([
                'id' => (string) Str::uuid(),
                'verified_purchase_id' => $reception,
                'code' => $item->code,
                'status' => 'OK',
                'purchase_item_id' => (string) $item->id,
            ]);
        }
    }

    /** Ce que le terminal a en cache pour ce chargement. */
    private function cacheDuTerminal(Chargement $chargement, array $codes): void
    {
        $cle = 'chrg:' . $chargement->reference;
        $this->clesRedis[] = $cle;

        foreach ($codes as $code) {
            Redis::zadd($cle, $code, $code);
        }
    }

    /** Le hash que PurchaseItemObserver calculerait pour l'achat dans son état actuel. */
    private function hashSelonLObservateur(Purchase $achat): string
    {
        $methode = new ReflectionMethod(PurchaseItemObserver::class, 'generateCrc32Hash');
        $methode->setAccessible(true);

        return $methode->invoke(
            new PurchaseItemObserver(),
            DB::table('purchases')->where('id', $achat->id)->first(),
            DB::table('purchase_items')->where('purchase_id', $achat->id)->select('code', 'weight')->get()
        );
    }
}
