<?php

namespace Tests\Feature\Purchase;

use App\Http\Livewire\Purchase\PurchaseExcel;
use App\Jobs\PurchaseExportDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Purchase;
use App\Models\Speculation;
use App\Models\User;
use App\Models\Year;
use App\Services\Purchase\PurchaseExportService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  LA PÉRIODE D'EXTRACTION ET SON GARDE-FOU
 * ============================================================================
 *
 * ----------------------------------------------------------------------------
 *  CE QUI A CHANGÉ
 * ----------------------------------------------------------------------------
 *
 * La période était FIGÉE À SEPT JOURS : le champ « date de fin » était en lecture
 * seule et recalculé à chaque changement de date de début. Extraire une campagne
 * demandait une cinquantaine d'allers-retours.
 *
 * ⚠️ ET CE N'ÉTAIT MÊME PAS UN BON GARDE-FOU. Borner en JOURS ne dit rien du
 * VOLUME demandé : une délégation de trois coopératives sur six mois pèse quelques
 * centaines de lignes, le Conseil sur trois mois à l'échelle nationale en pèse des
 * dizaines de milliers. La même limite brimait les uns et protégeait mal les
 * autres.
 *
 * La protection porte désormais sur le NOMBRE DE LIGNES, compté avant de mettre
 * quoi que ce soit en file.
 *
 * ----------------------------------------------------------------------------
 *  POURQUOI LE PLAFOND N'EST PLUS UNE QUESTION DE MÉMOIRE
 * ----------------------------------------------------------------------------
 *
 * Depuis l'écriture en flux, l'empreinte mémoire est constante quel que soit le
 * volume (voir PurchaseExportVolumeTest). Le seul facteur limitant est le TEMPS,
 * face au timeout du worker. Mesuré en local, avec trois sacs par achat :
 *
 *      5 000 lignes -> 2,5 s     15 000 -> 10 s     30 000 -> 21 s
 *
 * soit environ 0,7 ms par ligne.
 */
class PurchaseExportPeriodGuardTest extends TestCase
{
    use DatabaseTransactions;

    private Speculation $cacao;
    private Year $campagne;
    private User $delegue;
    private User $conseil;

    protected function setUp(): void
    {
        parent::setUp();

        $this->cacao = Speculation::factory()->cacao()->create();
        $this->campagne = Year::factory()->current()->forSpeculation($this->cacao)->create();

        $delegation = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $coop = Agribusiness::factory()->forDelegation($delegation)->create();

        $this->delegue = User::factory()->create([
            'type' => 'DELEGUE',
            'agribusiness_id' => $coop->id,
        ]);

        $this->conseil = User::factory()->create(['type' => 'CONSEIL']);

        session(['speculation_id' => $this->cacao->id]);
    }

    /** Un achat à une date donnée. */
    private function achat(string $reference, string $date): Purchase
    {
        return Purchase::factory()
            ->byUser($this->delegue)
            ->forYear($this->campagne)
            ->create(['reference' => $reference, 'created_at' => $date]);
    }

    /** La fenêtre d'extraction, montée avec les critères de l'écran. */
    private function fenetre(string $debut, string $fin)
    {
        return Livewire::actingAs($this->conseil)
            ->test(PurchaseExcel::class, [
                'queryPurchase' => [
                    'userId' => $this->conseil->id,
                    'speculation_id' => $this->cacao->id,
                ],
            ])
            ->set('email', 'destinataire@example.test')
            ->set('startDate', $debut)
            ->set('endDate', $fin);
    }

    // ------------------------------------------------------------------------
    // LA PÉRIODE EST LIBRE
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE TEST QUI FIGE RÉELLEMENT LA SUPPRESSION DES SEPT JOURS.
     *
     * L'ancienne fenêtre recalculait la date de fin à chaque changement de date de
     * début : « updatedStartDate() » y posait « début + 7 jours ». Ce test échoue
     * sur ce code, et lui seul — celui qui suit passerait dans les deux cas, parce
     * qu'il repose la date de fin APRÈS.
     *
     * ⚠️ La seconde moitié de l'ancienne contrainte vivait dans le GABARIT, sous
     * la forme d'un attribut « readonly » sur le champ de fin. Aucun test Livewire
     * ne peut l'atteindre : « set() » écrit la propriété sans passer par le
     * navigateur. C'est le genre de limite qu'il vaut mieux écrire ici que
     * découvrir en croyant être couvert.
     */
    public function test_choisir_une_date_de_debut_n_impose_plus_de_date_de_fin(): void
    {
        $composant = Livewire::actingAs($this->conseil)
            ->test(PurchaseExcel::class, [
                'queryPurchase' => [
                    'userId' => $this->conseil->id,
                    'speculation_id' => $this->cacao->id,
                ],
            ])
            ->set('startDate', '2026-01-01');

        $this->assertNotSame(
            '2026-01-08',
            $composant->get('endDate'),
            'La date de fin est de nouveau imposée à sept jours après le début.'
        );

        $this->assertNull($composant->get('endDate'), "La date de fin doit rester au choix de l'utilisateur.");
    }

    /** Une période longue est transmise telle quelle au job. */
    public function test_une_periode_de_plusieurs_mois_est_acceptee(): void
    {
        Queue::fake();

        $this->achat('EXP-JANVIER', '2026-01-15 10:00:00');
        $this->achat('EXP-AVRIL', '2026-04-20 10:00:00');

        $this->fenetre('2026-01-01', '2026-06-30')->call('exportSelected');

        Queue::assertPushed(PurchaseExportDataJob::class, function ($job) {
            return $job->startDate === '2026-01-01' && $job->endDate === '2026-06-30';
        });
    }

    /**
     * ⚠️ L'EXTRACTION PART SUR SA PROPRE FILE.
     *
     * Elle parcourt des dizaines de milliers d'achats et occuperait sinon, tout ce
     * temps, l'un des processus partagés par les SMS, les mails et les
     * synchronisations — qui doivent partir tout de suite. Ce test garde le
     * réglage : le supprimer ne casserait rien de visible, mais ferait traîner les
     * SMS des délégués à chaque extraction.
     */
    public function test_l_extraction_part_sur_la_file_dediee(): void
    {
        Queue::fake();

        $this->achat('EXP-1', '2026-01-15 10:00:00');

        $this->fenetre('2026-01-01', '2026-01-31')->call('exportSelected');

        Queue::assertPushedOn('exports', PurchaseExportDataJob::class);
    }

    // ------------------------------------------------------------------------
    // LE GARDE-FOU
    // ------------------------------------------------------------------------

    /**
     * Au-delà du plafond, on refuse — et on donne le CHIFFRE.
     *
     * ⚠️ Le message compte autant que le refus. « Réduisez la période » sans rien
     * d'autre laisse l'utilisateur deviner de combien ; lui dire qu'il en demande
     * trois pour un plafond de deux lui dit quoi faire.
     */
    public function test_au_dela_du_plafond_l_extraction_est_refusee(): void
    {
        Queue::fake();

        config(['setbc.exports.purchase_max_rows' => 2]);

        $this->achat('EXP-1', '2026-01-10 10:00:00');
        $this->achat('EXP-2', '2026-01-11 10:00:00');
        $this->achat('EXP-3', '2026-01-12 10:00:00');

        $composant = $this->fenetre('2026-01-01', '2026-01-31')->call('exportSelected');

        Queue::assertNothingPushed();

        $composant->assertSee('3');
        $this->assertStringContainsString('3', $composant->get('dateError'));
    }

    /** Juste sous le plafond, l'extraction part. */
    public function test_juste_sous_le_plafond_l_extraction_part(): void
    {
        Queue::fake();

        config(['setbc.exports.purchase_max_rows' => 2]);

        $this->achat('EXP-1', '2026-01-10 10:00:00');
        $this->achat('EXP-2', '2026-01-11 10:00:00');

        $this->fenetre('2026-01-01', '2026-01-31')->call('exportSelected');

        Queue::assertPushed(PurchaseExportDataJob::class);
    }

    /**
     * ⚠️ AUCUN ACHAT : ON LE DIT, ON N'ENVOIE PAS UN CLASSEUR VIDE.
     *
     * Recevoir par mail un fichier ne contenant que sa ligne d'en-têtes est
     * déroutant : l'utilisateur croit à une panne et recommence, ce qui recharge le
     * serveur pour rien.
     */
    public function test_une_periode_sans_achat_ne_declenche_aucune_extraction(): void
    {
        Queue::fake();

        $this->achat('EXP-1', '2026-01-15 10:00:00');

        $composant = $this->fenetre('2025-01-01', '2025-01-31')->call('exportSelected');

        Queue::assertNothingPushed();
        $this->assertStringContainsString('Aucun achat', $composant->get('dateError'));
    }

    /** La date de fin doit rester postérieure à la date de début. */
    public function test_une_periode_a_l_envers_est_refusee(): void
    {
        Queue::fake();

        $this->achat('EXP-1', '2026-01-15 10:00:00');

        $this->fenetre('2026-03-01', '2026-01-01')->call('exportSelected');

        Queue::assertNothingPushed();
    }

    // ------------------------------------------------------------------------
    // LE COMPTAGE LUI-MÊME
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE COMPTAGE DOIT RETIRER LE TRI — SANS QUOI SQL SERVER REFUSE LA REQUÊTE.
     *
     * La requête d'export se termine par « ORDER BY created_at DESC, id ». Or
     * « count() » de Laravel, contrairement à « paginate() », NE RETIRE PAS les
     * tris avant de poser son agrégat. SQL Server répond alors :
     *
     *     Column 'purchases.created_at' is invalid in the ORDER BY clause because
     *     it is not contained in either an aggregate function or the GROUP BY
     *
     * MySQL, lui, l'accepte sans broncher — le défaut serait donc INVISIBLE en
     * développement et systématique en production.
     *
     * ⚠️ Ce test ne peut PAS reproduire l'erreur sur MySQL. Il vérifie donc ce
     * qu'il peut vérifier ici : que la requête comptée ne porte plus aucun tri.
     * C'est la propriété qui protège la production.
     */
    public function test_la_requete_de_comptage_ne_porte_aucun_tri(): void
    {
        $service = new PurchaseExportService([
            'userId' => $this->conseil->id,
            'speculation_id' => $this->cacao->id,
        ]);

        $this->assertNotEmpty(
            $service->query()->getQuery()->orders,
            "La requête d'export doit être triée : c'est ce qui empêche les lignes de sauter d'une page à l'autre."
        );

        $this->assertEmpty(
            $service->query()->reorder()->getQuery()->orders,
            'Le comptage doit retirer le tri, sinon SQL Server refuse la requête.'
        );
    }

    /** Le comptage rend le même nombre que l'extraction elle-même. */
    public function test_le_comptage_annonce_le_nombre_reellement_extrait(): void
    {
        $this->achat('EXP-1', '2026-01-10 10:00:00');
        $this->achat('EXP-2', '2026-01-11 10:00:00');
        $this->achat('EXP-HORS', '2026-05-11 10:00:00');

        $service = new PurchaseExportService([
            'userId' => $this->conseil->id,
            'speculation_id' => $this->cacao->id,
            'start_date' => '2026-01-01',
            'end_date' => '2026-01-31',
        ]);

        $chemin = tempnam(sys_get_temp_dir(), 'guard') . '.xlsx';

        try {
            $ecrites = $service->ecrireClasseur($chemin);

            $this->assertSame(2, $service->nombreDeLignes());
            $this->assertSame(
                $service->nombreDeLignes(),
                $ecrites,
                "Le nombre annoncé à l'utilisateur diffère du nombre réellement écrit."
            );
        } finally {
            @unlink($chemin);
        }
    }
}
