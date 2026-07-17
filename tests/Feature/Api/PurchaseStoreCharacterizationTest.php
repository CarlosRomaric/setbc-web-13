<?php

namespace Tests\Feature\Api;

use App\Jobs\SendSmsJob;
use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\PaiementFailed;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\Support\FakePush;
use Tests\TestCase;

/**
 * ============================================================================
 *  CARACTÉRISATION DE PurchaseController::store()
 * ============================================================================
 *
 * ⚠️ CES TESTS NE DISENT PAS CE QUE store() DEVRAIT FAIRE.
 *    Ils disent ce qu'il FAIT AUJOURD'HUI, bugs compris.
 *
 * C'est tout leur intérêt. store() fait 330 lignes, n'a jamais eu le moindre test,
 * et c'est le chemin le plus critique de l'application : c'est lui qui crée l'achat
 * ET déclenche le paiement du producteur. On doit y ajouter la vérification OTP.
 *
 * On ne touche donc à rien tant que ces tests ne sont pas verts. Ils seront verts
 * AVANT la modification, et devront l'être encore APRÈS : c'est la seule preuve
 * qu'on n'a pas cassé le paiement en production en ajoutant notre fonctionnalité.
 *
 * ----------------------------------------------------------------------------
 *  CE QU'IL A FALLU NEUTRALISER, ET POURQUOI
 * ----------------------------------------------------------------------------
 *
 * Rendre cette méthode testable a demandé quatre décisions. Chacune correspond à
 * une dépendance que store() a sur le monde extérieur :
 *
 *   1. PANELYS (l'argent) — remplacé par Tests\Support\FakePush. Sans cela, chaque
 *      exécution de la suite déplacerait de l'argent réel.
 *
 *   2. LES SMS — Queue::fake(). SendSmsJob part en file d'attente, et comme
 *      QUEUE_CONNECTION vaut « sync » en test, il s'exécuterait pour de vrai et
 *      enverrait un SMS facturé.
 *
 *   3. REDIS — store() écrit la requête brute dans Redis (« achats:<id> »). On
 *      simule la façade : le test ne doit pas exiger un serveur Redis allumé.
 *
 *   4. L'OBSERVATEUR DE PurchaseItem — voir le long commentaire dans setUp(). C'est
 *      le point le plus délicat, et un vrai défaut d'infrastructure.
 */
class PurchaseStoreCharacterizationTest extends TestCase
{
    use DatabaseTransactions;

    private FakePush $push;
    private User $delegue;
    private Farmer $farmer;
    private Year $year;

    /** A-t-on fabriqué references.json nous-mêmes ? Alors on le retirera. */
    private bool $referencesFileCreated = false;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeReferencesFile();

        $this->neutralizeShutdownObservers();

        Queue::fake();

        /**
         * Redis est simulé pour DEUX raisons distinctes.
         *
         * 1. store() y écrit la requête brute (« achats:<id> »).
         * 2. La route purchase/store porte le middleware « custom_rate_limiter_sync »
         *    (PreventSameRequestSync), qui appelle Redis::exists() puis Redis::set()
         *    pour rejeter une requête identique répétée.
         *
         * On ne veut pas d'un serveur Redis allumé comme condition pour lancer les
         * tests. « exists » renvoie 0 : le middleware laisse donc passer, et c'est
         * exactement ce qu'on veut — on caractérise store(), pas le middleware, qui
         * est une couche indépendante avec ses propres règles.
         */
        Redis::shouldReceive('exists')->andReturn(0);
        Redis::shouldReceive('set')->andReturn(true);
        Redis::shouldReceive('get')->andReturn(null);

        /**
         * ⚠️ ON DÉSACTIVE PreventSameRequestSync — POUR LES TESTS UNIQUEMENT.
         *
         * Que les choses soient claires : ce middleware est ESSENTIEL et il
         * fonctionne parfaitement en production comme en qualité, qui tournent sur
         * SQL Server. Il n'est ni cassé, ni à corriger. On ne le désactive QUE dans
         * ce fichier de test, et withoutMiddleware() est une méthode du TestCase de
         * PHPUnit : elle n'a aucune existence hors des tests. La route
         * (routes/api.php) le porte toujours.
         *
         * Pourquoi il faut le désactiver ICI : son handle() choisit sa requête SQL
         * selon le moteur, et le choix est fait à la main —
         *
         *     // $dbms = 'mysql';
         *     $dbms = 'sqlserver';           // interrupteur basculé volontairement
         *
         * (voir le commit ff42f872, « Change database connection type from MySQL to
         * SQL Server »). La branche SQL Server est donc toujours prise, et sa syntaxe
         * « STRING_AGG(...) WITHIN GROUP (ORDER BY ...) » n'existe pas sur MariaDB :
         * en local, la requête lève une erreur SQL et l'achat renvoie 500. Le bloc
         * est dans handle(), pas dans une condition : il s'exécute à chaque achat.
         *
         * C'est donc un décalage d'ENVIRONNEMENT (local MySQL contre prod SQL
         * Server), pas un défaut du middleware. On le met de côté pour caractériser
         * store(), qui est une couche distincte avec sa PROPRE protection
         * anti-doublon (le contrôle sur reference_synchro, testé plus bas).
         *
         * Piste éventuelle, à discuter en équipe et surtout pas à glisser dans ce
         * ticket : remplacer l'interrupteur manuel par
         * DB::connection()->getDriverName(), qui donnerait le bon moteur partout
         * sans rien basculer — et rendrait les achats testables en local.
         */
        $this->withoutMiddleware(\App\Http\Middleware\PreventSameRequestSync::class);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 1,
            'price' => 1000,
        ]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);
        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $agribusiness->id,
            'username_panelys' => '2250700000000',
        ]);

        $this->farmer = Farmer::factory()->create([
            'phone' => '0500000000',
            'agribusiness_id' => $agribusiness->id,
        ]);

        Passport::actingAs($this->delegue);
    }

    protected function tearDown(): void
    {
        if ($this->referencesFileCreated && file_exists(storage_path('app/references.json'))) {
            unlink(storage_path('app/references.json'));
        }

        parent::tearDown();
    }

    /**
     * ⚠️ LE PIÈGE QUI REND store() INTESTABLE EN L'ÉTAT.
     *
     * DEUX observateurs — PurchaseObserver et PurchaseItemObserver — recalculent le
     * hash de l'achat via register_shutdown_function(). Cette fonction ne s'exécute
     * pas à la fin de la requête : elle s'exécute à l'EXTINCTION DE PHP, c'est-à-dire
     * après TOUS les tests, après le rollback de DatabaseTransactions, et après la
     * destruction du conteneur de Laravel.
     *
     * À ce moment-là, « Purchase::find() » n'a plus de conteneur pour résoudre sa
     * connexion : cela lève une \Error. Or le try/catch des observateurs ne rattrape
     * que \Exception — et leur « Log::error » échouerait de toute façon, pour la même
     * raison. Résultat : « Target [ExceptionHandler] is not instantiable », un fatal
     * APRÈS la fin de la suite, et un code de sortie 255 alors que PHPUnit vient
     * d'afficher « tests passed ».
     *
     * C'est le pire des deux mondes : du rouge invisible. TOUJOURS vérifier le vrai
     * code de sortie, jamais seulement l'affichage.
     *
     * ----------------------------------------------------------------------------
     *  CE QU'ON RETIRE, ET CE QU'ON GARDE PRÉCIEUSEMENT
     * ----------------------------------------------------------------------------
     *
     * On ne retire que les événements au PASSÉ (created, updated, saved…), sur
     * lesquels les observateurs sont accrochés.
     *
     * Surtout PAS withoutEvents() ni flushEventListeners() : le modèle de base
     * (App\Models\Model) génère l'UUID dans l'événement « creating » — au PRÉSENT.
     * Les tuer tous ferait échouer chaque insertion, avec un message qui ne
     * mentionnerait jamais les événements.
     *
     * ----------------------------------------------------------------------------
     *  UN DÉFAUT DE PRODUCTION, PAS SEULEMENT DE TEST
     * ----------------------------------------------------------------------------
     *
     * register_shutdown_function n'a rien à faire dans un observateur Eloquent. Dans
     * un worker de queue (Horizon), le processus vit des heures : la fonction ne se
     * déclenche donc PAS à la fin de chaque job, et le « static $scheduled » persiste
     * d'un job à l'autre — un même achat ne serait planifié qu'une seule fois pour
     * toute la vie du worker. Ces recalculs de hash sont vraisemblablement
     * inopérants côté queue. Ticket à ouvrir ; la bonne primitive est DB::afterCommit.
     *
     * Conséquence assumée ici : ces tests ne couvrent pas le calcul du hash, qui est
     * la responsabilité des observateurs, pas de store().
     */
    private function neutralizeShutdownObservers(): void
    {
        $pastEvents = ['created', 'updated', 'saved', 'deleted', 'restored', 'forceDeleted'];

        foreach ([Purchase::class, PurchaseItem::class] as $model) {
            foreach ($pastEvents as $event) {
                Event::forget("eloquent.{$event}: {$model}");
            }
        }
    }

    /**
     * generateRef() lit storage/app/references.json avec file_get_contents().
     *
     * ⚠️ Ce fichier n'est PAS dans le dépôt (tout storage/app est gitignoré). S'il
     * manque, file_get_contents renvoie false, json_decode(false) renvoie null, et
     * « in_array($code, null) » lève une TypeError en PHP 8 : store() plante
     * intégralement. Sur un clone frais ou un déploiement neuf, AUCUN achat ne peut
     * donc aboutir.
     *
     * C'est un vrai défaut, à traiter dans un ticket dédié (generateRef devrait
     * survivre à l'absence du fichier). Ici, on se contente de le fabriquer pour
     * pouvoir tester — sans le laisser derrière nous.
     */
    private function fakeReferencesFile(): void
    {
        $path = storage_path('app/references.json');

        if (! file_exists($path)) {
            file_put_contents($path, json_encode([]));
            $this->referencesFileCreated = true;
        }
    }

    /** La charge utile qu'envoie le mobile. */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'id' => 'SYNC-' . uniqid(),
            'phone' => $this->farmer->phone,
            'farmer_id' => $this->farmer->id,
            'speculation_name' => 'Cacao',
            'amount_push' => 10000,
            'latitude' => '5.3',
            'longitude' => '-4.0',
            'type' => 'ACHAT',
            'certifications' => null,
            'weights' => json_encode([
                ['code' => 'SC-' . uniqid(), 'weight' => 10],
            ]),
        ], $overrides);
    }

    // ------------------------------------------------------------------------
    // LE PARCOURS NORMAL
    // ------------------------------------------------------------------------

    public function test_un_achat_paye_cree_l_achat_et_declenche_le_transfert(): void
    {
        $response = $this->postJson('/api/v1/purchase/store', $this->payload());

        $response->assertOk()->assertJson(['success' => true]);

        $purchase = Purchase::query()->where('farmer_id', $this->farmer->id)->first();
        $this->assertNotNull($purchase, "L'achat n'a pas été créé.");
        $this->assertSame('PAYE', $purchase->status);
        $this->assertSame('ONLINE', $purchase->origin);

        // Panelys a bien été appelé, une fois, vers le MATRICULE du producteur.
        $this->assertCount(1, $this->push->transfers);
        $this->assertSame($this->farmer->identifier, $this->push->transfers[0]['matricule']);
        $this->assertSame(10000, $this->push->transfers[0]['amount']);
    }

    /**
     * La référence de l'achat est celle que renvoie PANELYS, pas celle qu'on a
     * générée.
     *
     * C'est contre-intuitif et ça vaut d'être figé : store() génère une référence
     * (generateRef), la pose sur l'achat, appelle Panelys avec... puis REMPLACE sa
     * référence par le « transactionId » renvoyé. La référence d'origine ne survit
     * que dans « setbc_reference ».
     *
     * Ce détail nous concerne directement : c'est cette référence finale qu'on
     * devra inscrire dans otp_verifications.
     */
    public function test_la_reference_finale_est_celle_renvoyee_par_panelys(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $purchase = Purchase::query()->where('farmer_id', $this->farmer->id)->first();

        $referenceEnvoyee = $this->push->transfers[0]['reference'];

        $this->assertSame('TX-' . $referenceEnvoyee, $purchase->reference);
        $this->assertSame($referenceEnvoyee, $purchase->setbc_reference);
    }

    public function test_les_pesees_sont_enregistrees_et_valorisees_au_prix_de_la_campagne(): void
    {
        $codeA = 'SC-A' . uniqid();
        $codeB = 'SC-B' . uniqid();

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'weights' => json_encode([
                ['code' => $codeA, 'weight' => 10],
                ['code' => $codeB, 'weight' => 5],
            ]),
        ]))->assertOk();

        $purchase = Purchase::query()->where('farmer_id', $this->farmer->id)->first();

        // ⚠️ On cherche chaque ligne PAR SON CODE, sans jamais supposer l'ordre.
        // Une première version faisait « $items[0] » et « $items[1] » : elle a
        // échoué (5000 au lieu de 10000) parce qu'un SELECT sans ORDER BY ne
        // garantit AUCUN ordre. Le test aurait aussi bien pu passer par hasard sur
        // une machine et échouer sur une autre — pire encore qu'un échec franc.
        $items = PurchaseItem::query()
            ->where('purchase_id', $purchase->id)
            ->get()
            ->keyBy('code');

        $this->assertCount(2, $items);

        // price = 1000, donc 10 kg -> 10 000 et 5 kg -> 5 000.
        $this->assertEqualsWithDelta(10000, (float) $items[$codeA]->amount, 0.01);
        $this->assertEqualsWithDelta(5000, (float) $items[$codeB]->amount, 0.01);
    }

    /** Le reçu part par SMS au producteur. */
    public function test_un_sms_de_recu_est_envoye(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        Queue::assertPushed(SendSmsJob::class);
    }

    // ------------------------------------------------------------------------
    // LES REFUS
    // ------------------------------------------------------------------------

    public function test_un_producteur_inconnu_est_refuse(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'phone' => '0599999999',
            'farmer_id' => '00000000-0000-0000-0000-000000000000',
        ]))
            ->assertStatus(400)
            ->assertJson(['success' => false]);

        $this->assertCount(0, $this->push->transfers, 'Un transfert a été tenté sans producteur !');
    }

    /**
     * Le même « id » de synchronisation ne paie pas deux fois.
     *
     * C'est le garde-fou anti-doublon du mobile : si le réseau lâche et que
     * l'application renvoie le même achat, il ne doit pas être payé une seconde
     * fois. Un test qui vaut cher.
     */
    public function test_un_achat_deja_synchronise_n_est_pas_paye_deux_fois(): void
    {
        $payload = $this->payload();

        $this->postJson('/api/v1/purchase/store', $payload)->assertOk();
        $this->assertCount(1, $this->push->transfers);

        $this->postJson('/api/v1/purchase/store', $payload)
            ->assertStatus(400)
            ->assertJson(['success' => false]);

        // Et surtout : Panelys n'a PAS été rappelé.
        $this->assertCount(1, $this->push->transfers, 'Le producteur a été payé deux fois !');
    }

    /**
     * Quand Panelys refuse, la pesée est CONSERVÉE et le paiement marqué impayé.
     *
     * Le travail du producteur ne doit jamais disparaître parce qu'un service
     * externe a hoqueté : l'achat reste, en IMPAYE, et un PaiementFailed est créé
     * pour permettre de réessayer depuis « Paiement en attente ».
     */
    public function test_un_refus_de_panelys_conserve_la_pesee_en_impaye(): void
    {
        $this->push->shouldFail = true;

        $this->postJson('/api/v1/purchase/store', $this->payload())
            ->assertStatus(400)
            ->assertJson(['success' => false]);

        $purchase = Purchase::query()->where('farmer_id', $this->farmer->id)->first();
        $this->assertNotNull($purchase, "La pesée a été perdue à cause d'un refus de paiement !");
        $this->assertSame('IMPAYE', $purchase->status);

        $this->assertSame(
            1,
            PaiementFailed::query()->where('user_id', $this->delegue->id)->count(),
            "Aucun PaiementFailed : le délégué ne pourra pas réessayer."
        );
    }
}
