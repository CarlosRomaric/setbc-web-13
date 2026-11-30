<?php

namespace Tests\Feature\Api;

use App\Models\Agribusiness;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use App\Models\Purchase;
use App\Services\PanelysPushClient;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Laravel\Passport\Passport;
use Tests\Support\FakePanelysPushClient;
use Tests\Support\FakePush;
use Tests\Support\NeedsPurchaseReferencesFile;
use Tests\Support\NeutralizesShutdownObservers;
use Tests\TestCase;

/**
 * ============================================================================
 *  PAR QUEL CANAL L'ACHAT A-T-IL ÉTÉ PAYÉ ?
 * ============================================================================
 *
 * Le mobile nomme le canal dans « gateway ». Une seule valeur est nommée :
 * « MOBILE MONEY ». Un achat direct n'envoie rien. store() en garde trace :
 *
 *   purchases.gateway            -> « MOBILE MONEY » ou NULL (direct)
 *   purchases.mobile_money_phone -> la DESTINATION, figée au moment de l'achat
 *
 * ----------------------------------------------------------------------------
 *  LE POINT DE SÉCURITÉ QUE CES TESTS PROTÈGENT
 * ----------------------------------------------------------------------------
 *
 * La destination d'un achat Mobile Money est le numéro ACTIF de la fiche — celui
 * confirmé par un code SMS envoyé au producteur. Le mobile transmet bien un
 * numéro destinataire (receiver_reference), mais store() ne lui fait pas
 * confiance : il exige que ce numéro CORRESPONDE au numéro actif, et refuse sinon.
 * Sans ce contrôle, un délégué glisserait le sien à l'achat, et l'argent partirait
 * chez lui — la mécanique OTP ne servirait plus à rien.
 *
 * C'est test_un_achat_mobile_money_dont_le_receiver_ne_correspond_pas_est_refuse()
 * qui le tient.
 *
 * (Le montage — Panelys, SMS, Redis, observateurs — reprend celui de
 * PurchaseStoreCharacterizationTest, où chaque neutralisation est expliquée.)
 */
class PurchaseGatewayTest extends TestCase
{
    use DatabaseTransactions;
    use NeedsPurchaseReferencesFile;
    use NeutralizesShutdownObservers;

    private FakePush $push;
    private User $delegue;
    private Farmer $farmer;
    private Year $year;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createReferencesFileIfMissing();
        $this->neutralizeShutdownObservers();

        Queue::fake();

        Redis::shouldReceive('exists')->andReturn(0);
        Redis::shouldReceive('set')->andReturn(true);
        Redis::shouldReceive('get')->andReturn(null);

        $this->withoutMiddleware(\App\Http\Middleware\PreventSameRequestSync::class);

        $this->push = new FakePush();
        $this->app->instance('push', $this->push);

        /**
         * ⚠️ DEUX CLIENTS PUSH, DEUX FAUX — l'un ne remplace pas l'autre.
         *
         * La ligne au-dessus remplace Panelys\Push\Push, lié sous « push » et
         * résolu par la façade PanelysPush. Celle-ci remplace
         * App\Services\PanelysPushClient, une AUTRE classe, résolue par son nom
         * (app(PanelysPushClient::class)) dans le parcours « dépôt + versement
         * Mobile Money » de PurchaseController::store.
         *
         * Sans cette seconde ligne, le vrai client partait appeler la passerelle
         * pendant la suite de tests : l'appel échouait, le dépôt était réputé
         * refusé, et les huit tests d'achat Mobile Money tombaient en 400. Rien
         * dans le message d'échec ne laissait deviner qu'un appel réseau était en
         * cause — seulement « Expected 200, received 400 ».
         */
        $this->pushClient = new FakePanelysPushClient();
        $this->app->instance(PanelysPushClient::class, $this->pushClient);

        $speculation = Speculation::factory()->create(['speculation_name' => 'Cacao']);
        $this->year = Year::factory()->create([
            'speculation_id' => $speculation->id,
            'state' => 1,
            'price' => 1000,
        ]);

        $agribusiness = Agribusiness::factory()->create(['pos_id' => 'POS-001']);

        // La coopérative du délégué est ouverte au Mobile Money : sans cela, la
        // liste livrée (vide) refuserait tous les achats Mobile Money de ce fichier.
        // Les tests « coopérative fermée » plus bas la retirent de la liste.
        config(['interoperabilite.cooperatives_ouvertes' => [$agribusiness->reference]]);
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
        $this->removeReferencesFileIfCreated();

        parent::tearDown();
    }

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

    private function lastPurchase(): ?Purchase
    {
        return Purchase::query()->where('farmer_id', $this->farmer->id)->first();
    }

    /** Donne au producteur un numéro Mobile Money ACTIF (déjà confirmé par OTP). */
    private function withActiveMobileMoney(string $phone = '0700000001'): void
    {
        FarmerMobileMoneyNumber::create([
            'farmer_id' => $this->farmer->id,
            'phone' => $phone,
            'status' => FarmerMobileMoneyNumber::STATUS_ACTIVE,
            'created_by' => $this->delegue->id,
        ]);
    }

    // ------------------------------------------------------------------------
    // LE CANAL DIRECT (PAR DÉFAUT)
    // ------------------------------------------------------------------------

    /** Sans gateway, l'achat est direct : la colonne reste NULL, aucun numéro figé. */
    public function test_sans_gateway_l_achat_est_direct(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertNull($purchase->gateway);
        $this->assertNull($purchase->mobile_money_phone);
        $this->assertFalse($purchase->isMobileMoney());
    }

    /**
     * Une valeur de gateway autre que « MOBILE MONEY » est traitée comme un achat
     * direct : on ne devine pas un canal Mobile Money à partir d'un libellé inconnu.
     */
    public function test_un_gateway_inconnu_est_traite_comme_direct(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => 'ESPECES',
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertNull($purchase->gateway);
        $this->assertNull($purchase->mobile_money_phone);
    }

    // ------------------------------------------------------------------------
    // LE PAIEMENT MOBILE MONEY
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI PROUVE QUE LE FAUX SERT VRAIMENT.
     *
     * Un achat Mobile Money passe désormais par un DÉPÔT + VERSEMENT réel
     * (PurchaseController::store -> PanelysPushClient::depositWithMomoPayout),
     * qui laisse une trace dans farmer_payouts.
     *
     * Sans cette vérification, les tests voisins seraient satisfaits d'un 200
     * obtenu par n'importe quel chemin — y compris un chemin où le versement
     * n'aurait pas eu lieu du tout. On regarde donc que le client a bien été
     * appelé, et que le versement atteint l'état attendu :
     * COMPLETED_PENDING_SETTLEMENT, soit « dépôt abouti, règlement Mobile Money
     * lancé mais pas encore réglé » — le règlement est asynchrone.
     */
    public function test_un_achat_mobile_money_declenche_le_depot_et_le_versement(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertOk();

        $this->assertCount(
            1,
            $this->pushClient->calls,
            "Le client Mobile Money n'a pas été appelé : soit le parcours a changé, "
                . "soit le faux n'est plus branché et c'est le VRAI client qui part."
        );

        $payout = \App\Models\FarmerPayout::query()->latest('id')->first();

        $this->assertNotNull($payout, "Aucun versement n'a été tracé dans farmer_payouts.");
        $this->assertSame(\App\Models\FarmerPayout::STATE_COMPLETED_PENDING_SETTLEMENT, $payout->state);

        // La destination est bien le numéro CONFIRMÉ de la fiche.
        $this->assertSame('0700000001', $payout->receiver_reference);
    }

    /**
     * ========================================================================
     *  ⚠️ DÉPÔT REFUSÉ PAR PANELYS : L'ACHAT NE DOIT PAS ÊTRE PAYÉ
     * ========================================================================
     *
     * Constaté en QA : l'API a répondu 200 « Purchase successfully created »
     * avec status PAYE et une date de paiement, alors que Panelys avait refusé
     * le dépôt (code 900118) et sauté le versement. Le producteur n'avait rien
     * reçu.
     *
     * ⚠️ CE QUI REND LE CAS PIÉGEUX : Panelys renvoie une
     * « transactionReference » MÊME sur un dépôt FAILED. La machine à états y
     * lisait la preuve que le dépôt était passé.
     *
     * Ce test part du bout de la chaîne — la réponse HTTP et la ligne en base —
     * parce que c'est là que le mensonge se voit. Un test qui ne vérifierait
     * que l'état du versement laisserait passer une régression du contrôleur.
     */
    public function test_un_depot_refuse_ne_marque_pas_l_achat_paye(): void
    {
        $this->withActiveMobileMoney('0700000001');
        $this->pushClient->shouldFailWithReference = true;

        $reponse = $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]));

        // L'appel a bien eu lieu : sans cette vérification, un parcours qui
        // n'appellerait plus la passerelle passerait ce test pour de mauvaises
        // raisons.
        $this->assertCount(1, $this->pushClient->calls);

        $payout = \App\Models\FarmerPayout::query()->latest('id')->first();
        $this->assertNotNull($payout);
        $this->assertSame(
            \App\Models\FarmerPayout::STATE_DEPOSIT_FAILED,
            $payout->state,
            'Un dépôt refusé doit être un DEPOSIT_FAILED, malgré la référence renvoyée.'
        );

        // La conséquence métier, celle qui compte : aucun achat payé.
        $achat = $this->lastPurchase();

        if ($achat !== null) {
            $this->assertNotSame(
                'PAYE',
                $achat->status,
                "L'achat est marqué PAYE alors que le producteur n'a rien reçu."
            );
        }

        $this->assertNotEquals(200, $reponse->status(), 'Un dépôt refusé ne doit pas répondre 200.');
    }

    /**
     * ========================================================================
     *  LE REFUS DOIT SE VOIR DANS LE BACK-OFFICE, PAS SEULEMENT DANS LES LOGS
     * ========================================================================
     *
     * Un achat dont le dépôt a été refusé doit être RETROUVABLE par un humain :
     * dans l'historique des achats (statut IMPAYE), et sur l'écran des paiements
     * en échec, avec de quoi comprendre — le motif de Panelys, le bon montant,
     * le bon destinataire.
     *
     * ⚠️ LE MONTANT EST LE PIÈGE. Sur un achat Mobile Money, « amount_push »
     * vaut ZÉRO : rien ne transite par le compte push, tout passe par le dépôt.
     * L'écran des paiements en échec afficherait donc « 0 FCFA » pour un achat
     * de 14 000 — un chiffre parfaitement lisible, et faux. Le montant retenu
     * doit être celui du dépôt.
     */
    public function test_un_depot_refuse_est_retrouvable_dans_le_back_office(): void
    {
        $this->withActiveMobileMoney('0700000001');
        $this->pushClient->shouldFailWithReference = true;

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            // ⚠️ Le vrai payload du mobile porte amount_push = 0 sur un achat
            // Mobile Money : rien ne transite par le compte push, tout passe par
            // le dépôt. C'est ce qui rend le montant en échec faux.
            'amount_push' => 0,
            'deposit_amount' => 14000,
            'payout_amount' => 14000,
        ]));

        // 1. L'historique des achats : le statut porte l'échec.
        $achat = $this->lastPurchase();
        $this->assertNotNull($achat, "L'achat doit exister : la pesée est conservée.");
        $this->assertSame('IMPAYE', $achat->status);

        // 2. L'écran des paiements en échec : la ligne existe et elle est juste.
        $echec = \App\Models\PaiementFailed::query()->latest('id')->first();
        $this->assertNotNull($echec, "Aucune ligne dans paiement_failed : l'échec serait invisible.");

        $this->assertEquals(
            14000,
            (int) $echec->amount,
            "Le montant en échec vaut 0 : sur un achat Mobile Money, amount_push est nul, "
                . "c'est le montant du DÉPÔT qui est en jeu."
        );

        $this->assertSame(
            '0700000001',
            $echec->receiver,
            "Le destinataire doit être le numéro Mobile Money visé, pas le téléphone de la fiche."
        );

        $this->assertStringContainsString(
            'indisponible',
            (string) $echec->reason,
            'Le motif de Panelys doit être conservé : sans lui, personne ne sait pourquoi.'
        );
    }

    /**
     * ========================================================================
     *  ⚠️ LE SMS D'ÉCHEC ANNONÇAIT « 0 XOF » AU PRODUCTEUR
     * ========================================================================
     *
     * Quand un dépôt Mobile Money est refusé, un SMS part à l'agent ET au
     * producteur pour dire que le paiement a échoué. Le montant qu'il annonçait
     * venait de « amount_push » — nul sur ce canal, puisque rien ne transite par
     * le compte push et que tout passe par le dépôt.
     *
     * Le producteur recevait donc, pour un achat de 14 000 :
     *
     *     « Le paiement de 0 XOF (...) a echoue. »
     *
     * Un message parfaitement lisible, et faux, sur lequel personne ne pouvait
     * agir : ni le producteur qui ignore ce qu'on lui doit, ni l'agent qui ne
     * sait pas ce qu'il doit relancer.
     *
     * ⚠️ C'EST LE MÊME DÉFAUT QUE SUR LA LIGNE DES PAIEMENTS EN ÉCHEC, corrigé
     * là-bas et oublié ici. Un montant qui suit le canal doit le suivre PARTOUT
     * où il est affiché — l'écran, l'export, et le SMS.
     */
    public function test_le_sms_d_echec_annonce_le_montant_en_echec(): void
    {
        $this->withActiveMobileMoney('0700000001');
        $this->pushClient->shouldFailWithReference = true;

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            // Le vrai payload du mobile : rien sur le push, tout sur le dépôt.
            'amount_push' => 0,
            'deposit_amount' => 14000,
            'payout_amount' => 14000,
        ]));

        Queue::assertPushed(\App\Jobs\SendSmsJob::class, function ($job) {
            return str_contains($job->content, 'a echoue');
        }, "Aucun SMS d'echec n'est parti.");

        Queue::assertPushed(\App\Jobs\SendSmsJob::class, function ($job) {
            if (! str_contains($job->content, 'a echoue')) {
                return false;
            }

            return str_contains($job->content, '14000 XOF');
        }, "Le SMS annonce « 0 XOF » : le montant vient d amount_push, nul sur ce canal.");
    }

    /** Numéro actif + receiver correspondant : l'achat fige le numéro confirmé. */
    public function test_un_achat_mobile_money_fige_le_numero_actif(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertSame(Purchase::GATEWAY_MOBILE_MONEY, $purchase->gateway);
        $this->assertSame('0700000001', $purchase->mobile_money_phone);
        $this->assertTrue($purchase->isMobileMoney());
    }

    /**
     * ============================================================================
     *  LA RÉPARTITION DU MONTANT D'UN ACHAT
     * ============================================================================
     *
     * Le mobile calcule la répartition et transmet chaque part ; le serveur les
     * enregistre telles quelles, sans les recalculer :
     *
     *   total_amount_purchase -> le montant TOTAL de l'achat.
     *   amount_cash           -> la part réglée en ESPÈCES (les DEUX parcours).
     *   amount_push           -> la part créditée sur la CARTE PUSH.
     *   deposit_amount        -> la part versée en MOBILE MONEY.
     *
     * ⚠️ « amount_cash » est bien le nom envoyé par le mobile ; la colonne, elle,
     * s'appelle « cash_amount ». Les mêmes mots dans l'ordre inverse. Voir le test
     * dédié plus bas, qui verrouille précisément ce point. Les trois autres champs,
     * eux, portent bien le nom de leur colonne.
     *
     * Ici : 10 000 F de pesée, dont 6 300 F sur le compte Mobile Money et 3 700 F
     * en espèces. L'achat complète aussi le numéro actif avec ses infos de routage
     * (préfixe pays, point de vente). Rien n'est encore VERSÉ — on enregistre.
     */
    /**
     * ========================================================================
     *  ⚠️ ON NE REVERSE JAMAIS PLUS QUE CE QU'ON A DÉPOSÉ
     * ========================================================================
     *
     * Constaté en QA sur un achat MIXTE de 28 000 F : 8 000 réglés en espèces,
     * 20 000 à verser sur le Mobile Money. Le mobile a envoyé
     * « payout_amount: 28000 » — le TOTAL de l'achat — et le serveur l'a
     * transmis tel quel à Panelys :
     *
     *     depositAmount : 20000     ce qui entre sur la carte
     *     payoutAmount  : 28000     ce qui en sort         (!)
     *
     * Panelys a accepté. Le producteur a donc touché 28 000 sur son téléphone
     * PLUS 8 000 en espèces, soit 36 000 pour un achat de 28 000. Huit mille
     * francs créés à chaque achat mixte — et la réponse annonçait « Opération
     * effectuée avec succès ».
     *
     * ⚠️ LA RÈGLE : le versement ne peut pas dépasser le dépôt, jamais. C'est le
     * même argent qui entre puis ressort. Le serveur ne se fie donc plus au
     * « payout_amount » de la requête : il verse ce qu'il a déposé.
     *
     * Un montant qui vient du client et qui décide combien d'argent sort d'un
     * compte doit être recalculé côté serveur, pas recopié.
     */
    public function test_un_achat_mixte_ne_reverse_que_le_montant_depose(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'total_amount_purchase' => 28000,
            'deposit_amount' => 20000,
            'amount_cash' => 8000,
            'amount_push' => 0,
            // Ce que le mobile envoie reellement : le TOTAL de l'achat.
            'payout_amount' => 28000,
        ]))->assertOk();

        $envoi = $this->pushClient->lastCall();

        $this->assertSame(20000, $envoi['depositAmount']);
        $this->assertSame(
            20000,
            $envoi['payoutAmount'],
            'Le versement depasse le depot : de l argent serait cree a chaque achat mixte.'
        );

        // Et la trace locale dit la meme chose que ce qui est parti.
        $payout = \App\Models\FarmerPayout::query()->latest('id')->first();
        $this->assertEquals(20000, $payout->payout_amount);
    }

    public function test_un_achat_mobile_money_enregistre_les_montants_et_le_routage(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'receiver_prefix' => '225',
            'pos_id' => '1143',
            'total_amount_purchase' => 10000,
            'deposit_amount' => 6300,
            'amount_cash' => 3700,
            'amount_push' => 0,
        ]))->assertOk();

        $purchase = $this->lastPurchase();
        $this->assertEquals(10000, $purchase->total_amount_purchase);
        $this->assertEquals(6300, $purchase->deposit_amount);
        $this->assertEquals(3700, $purchase->cash_amount);

        $number = $this->farmer->activeMobileMoneyNumber()->first();
        $this->assertSame('225', $number->receiver_prefix);
        $this->assertSame('1143', $number->pos_id);
    }

    /**
     * ⚠️ LE BUG DE LA LIGNE « MONTANT ESPÈCE » SUR LE DÉTAIL D'UNE TRANSACTION.
     *
     * cash_amount était DÉDUIT côté serveur, « total − amount_push », pour tous les
     * achats. Or un achat Mobile Money ne crédite jamais la carte push : amount_push
     * y vaut 0, donc la soustraction rendait le TOTAL de l'achat. La page de détail
     * affichait ainsi l'intégralité de la pesée comme si elle avait été remise en
     * main propre, alors que l'essentiel était parti sur le compte Mobile Money.
     *
     * La part espèces est désormais celle que le mobile transmet — surtout PAS le
     * total de l'achat.
     */
    public function test_la_part_especes_d_un_achat_mobile_money_n_est_pas_le_total(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'total_amount_purchase' => 10000,
            'deposit_amount' => 6300,
            'amount_cash' => 3700,
            'amount_push' => 0,
        ]))->assertOk();

        $purchase = $this->lastPurchase();

        $this->assertEquals(3700, $purchase->cash_amount, "La part espèces doit être celle transmise par le mobile.");
        $this->assertNotEquals(10000, $purchase->cash_amount, "La part espèces ne doit JAMAIS valoir le total de l'achat.");
    }

    /**
     * ⚠️ LE NOM DU CHAMP N'EST PAS LE MÊME DES DEUX CÔTÉS.
     *
     * Le mobile envoie la part espèces sous « amount_cash ». La colonne, elle,
     * s'appelle « cash_amount » : les mêmes mots, dans l'ordre inverse. Le serveur
     * lisait la requête avec le nom de la COLONNE, ne trouvait donc rien, et la part
     * espèces n'était jamais enregistrée — elle retombait sur le repli.
     *
     * Ce test envoie EXACTEMENT ce que le mobile envoie. S'il devient rouge, c'est
     * que quelqu'un a « harmonisé » les deux noms côté serveur sans que le mobile
     * ait changé. Seule la part espèces est concernée : deposit_amount,
     * amount_push et total_amount_purchase portent bien le nom de leur colonne.
     */
    public function test_la_part_especes_est_lue_sous_le_nom_amount_cash(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'total_amount_purchase' => 10000,
            'deposit_amount' => 6300,
            // Le nom tel que le mobile l'envoie — surtout pas « cash_amount ».
            'amount_cash' => 3700,
            'amount_push' => 0,
        ]))->assertOk();

        $this->assertEquals(3700, $this->lastPurchase()->cash_amount);
    }

    /**
     * Un montant à ZÉRO est un montant RENSEIGNÉ : il doit être enregistré tel quel,
     * et non déclencher le repli.
     *
     * Le cas se produit dès qu'un achat est réglé intégralement, sans espèces. Ici
     * un achat DIRECT : 10 000 F de pesée, 4 000 F sur la carte push, et le mobile
     * annonce 0 F d'espèces. Le repli, lui, aurait calculé 6 000 F — c'est ce que
     * donnerait un test de présence trop naïf (empty(), ou un simple if sur la
     * valeur), qui prend zéro pour « absent ».
     */
    public function test_une_part_especes_a_zero_est_enregistree_telle_quelle(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'amount_cash' => 0,
            'amount_push' => 4000,
        ]))->assertOk();

        $this->assertEquals(0, $this->lastPurchase()->cash_amount);
    }

    /**
     * Le repli pour les mobiles encore déployés : sans part espèces transmise, un
     * achat DIRECT retombe sur l'ancien calcul « total − amount_push ». Ici 10 000 F
     * de pesée dont 4 000 F sur la carte push, donc 6 000 F en espèces.
     */
    public function test_un_achat_direct_sans_part_especes_retombe_sur_total_moins_push(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'amount_push' => 4000,
        ]))->assertOk();

        $this->assertEquals(6000, $this->lastPurchase()->cash_amount);
    }

    /**
     * Le même repli, côté Mobile Money, ne doit SURTOUT PAS reprendre l'ancien
     * calcul : il rendrait le total de l'achat. Sans part espèces transmise, on
     * préfère zéro à un montant faux.
     */
    public function test_un_achat_mobile_money_sans_part_especes_ne_retombe_pas_sur_le_total(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'deposit_amount' => 10000,
            'amount_push' => 0,
        ]))->assertOk();

        $this->assertEquals(0, $this->lastPurchase()->cash_amount);
    }

    /** Un achat direct ne porte aucun montant Mobile Money : la colonne reste NULL. */
    public function test_un_achat_direct_ne_porte_aucun_montant_mobile_money(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'deposit_amount' => 6300,
        ]))->assertOk();

        $this->assertNull($this->lastPurchase()->deposit_amount);
    }

    /**
     * ⚠️ LE COMPORTEMENT ARGENT : un achat Mobile Money NE TRANSFÈRE RIEN sur le
     * compte push, même quand amount_push est renseigné. On ne fait qu'enregistrer,
     * en attendant l'API de versement Mobile Money. L'achat est tout de même validé
     * (PAYE), à la demande.
     */
    public function test_un_achat_mobile_money_ne_transfere_rien_sur_le_push(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'amount_push' => 10000, // renseigné, mais ne doit PAS partir sur le push
        ]))->assertOk();

        $this->assertCount(0, $this->push->transfers, "Aucun transfert push ne doit avoir lieu pour un achat Mobile Money.");
        $this->assertSame('PAYE', $this->lastPurchase()->status);
    }

    /** Un achat direct avec un montant push, lui, déclenche bien le transfert push. */
    public function test_un_achat_direct_transfere_sur_le_push(): void
    {
        $this->postJson('/api/v1/purchase/store', $this->payload([
            'amount_push' => 10000,
        ]))->assertOk();

        $this->assertCount(1, $this->push->transfers);
        $this->assertSame(10000, $this->push->transfers[0]['amount']);
    }

    /**
     * ⚠️ LE TEST QUI PROTÈGE TOUT LE DISPOSITIF.
     *
     * Le mobile a beau envoyer un numéro destinataire différent du numéro actif
     * confirmé, store() refuse l'achat. Si ce test tombe parce que quelqu'un a
     * « fait confiance au numéro du mobile », c'est la faille que l'OTP ferme qui
     * vient de se rouvrir.
     */
    public function test_un_achat_mobile_money_dont_le_receiver_ne_correspond_pas_est_refuse(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            // Le numéro du délégué, glissé dans la requête : il ne correspond pas.
            'receiver_reference' => '0799999999',
        ]))->assertStatus(400)->assertJson(['success' => false]);

        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }

    /**
     * La destination figée est celle de la FICHE, jamais un numéro brut de la
     * requête : même si le mobile glisse un « mobile_money_phone », c'est le numéro
     * actif confirmé qui est enregistré.
     */
    public function test_la_destination_vient_de_la_fiche_et_jamais_de_la_requete(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
            'mobile_money_phone' => '0799999999', // doit être ignoré
        ]))->assertOk();

        $this->assertSame('0700000001', $this->lastPurchase()->mobile_money_phone);
    }

    /**
     * Le receiver peut arriver avec le préfixe pays : « 2250700000001 » désigne le
     * même compte que « 0700000001 » et doit donc être accepté.
     */
    public function test_un_receiver_avec_prefixe_pays_correspond(): void
    {
        $this->withActiveMobileMoney('0700000001');

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '2250700000001',
        ]))->assertOk();

        $this->assertSame('0700000001', $this->lastPurchase()->mobile_money_phone);
    }

    /**
     * Sans numéro actif, un paiement Mobile Money n'a aucune destination confirmée :
     * on refuse, et AUCUN achat n'est créé — le garde est placé avant l'écriture.
     */
    public function test_un_achat_mobile_money_sans_numero_actif_est_refuse(): void
    {
        $this->assertNull($this->farmer->activeMobileMoneyNumber);

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertStatus(400)->assertJson(['success' => false]);

        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }

    // ------------------------------------------------------------------------
    // COOPÉRATIVE ABSENTE DE config/interoperabilite.php
    // ------------------------------------------------------------------------

    /** La liste ne contient qu'une AUTRE coopérative : celle du délégué est fermée. */
    private function fermerLaCooperative(): void
    {
        config(['interoperabilite.cooperatives_ouvertes' => ['SC999999']]);
    }

    /**
     * ⚠️ LE TEST QUI COMPTE : coopérative fermée, AUCUN argent ne part.
     * Ni appel Panelys, ni versement tracé, ni en-tête d'achat.
     */
    public function test_cooperative_fermee_un_achat_mobile_money_est_refuse_sans_rien_deposer(): void
    {
        $this->withActiveMobileMoney('0700000001');
        $this->fermerLaCooperative();

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertStatus(400)->assertJson([
            'success' => false,
            'error_code' => \App\Support\InteroperabiliteAccess::ERROR_CODE,
        ]);

        $this->assertCount(0, $this->pushClient->calls, "Panelys ne doit pas être appelé.");
        $this->assertSame(0, \App\Models\FarmerPayout::count(), "Aucun versement ne doit être tracé.");
        $this->assertNull($this->lastPurchase(), "Aucun achat ne doit être créé.");
    }

    /** La fermeture ne touche que le Mobile Money : l'achat direct passe. */
    public function test_cooperative_fermee_un_achat_direct_passe(): void
    {
        $this->fermerLaCooperative();

        $this->postJson('/api/v1/purchase/store', $this->payload())->assertOk();

        $this->assertNotNull($this->lastPurchase());
    }

    /** Coopérative dans la liste : l'achat Mobile Money part comme avant. */
    public function test_cooperative_dans_la_liste_un_achat_mobile_money_passe(): void
    {
        $this->withActiveMobileMoney('0700000001');
        config(['interoperabilite.cooperatives_ouvertes' => ['SC999999', $this->delegue->agribusiness->reference]]);

        $this->postJson('/api/v1/purchase/store', $this->payload([
            'gateway' => Purchase::GATEWAY_MOBILE_MONEY,
            'receiver_reference' => '0700000001',
        ]))->assertOk();

        $this->assertCount(1, $this->pushClient->calls);
    }

}
