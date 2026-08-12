<?php

namespace Tests\Feature\Farmer;

use App\Http\Livewire\Farmer\MobileMoneyNumbers;
use App\Jobs\StoreFarmerHashInRedisJob;
use App\Models\Farmer;
use App\Models\FarmerMobileMoneyNumber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * ============================================================================
 *  GÉRER LES NUMÉROS MOBILE MONEY D'UN PRODUCTEUR (activer / désactiver)
 * ============================================================================
 *
 * Depuis la colonne « Actions » du tableau des producteurs, un bouton ouvre la
 * modale MobileMoneyNumbers. Elle liste l'historique des numéros et permet d'en
 * activer/désactiver un. La règle à protéger : UN SEUL numéro actif à la fois.
 *
 * Ces tests figent cette règle à deux niveaux — le modèle (qui la porte) et la
 * modale Livewire (qui l'expose) — et vérifient qu'on ne peut toucher qu'aux
 * numéros du bon producteur.
 */
class MobileMoneyNumbersManagementTest extends TestCase
{
    use DatabaseTransactions;

    /** Crée un numéro Mobile Money pour un producteur, avec le statut voulu. */
    private function makeNumber(Farmer $farmer, string $phone, string $status): FarmerMobileMoneyNumber
    {
        return FarmerMobileMoneyNumber::create([
            'farmer_id' => $farmer->id,
            'phone' => $phone,
            'status' => $status,
        ]);
    }

    // ------------------------------------------------------------------------
    //  Le modèle : la règle « un seul actif » vit ici
    // ------------------------------------------------------------------------

    /** Activer un numéro bascule l'ancien actif en inactif : il n'en reste qu'un. */
    public function test_activer_un_numero_desactive_le_precedent(): void
    {
        $farmer = Farmer::factory()->create();
        $ancien = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);
        $nouveau = $this->makeNumber($farmer, '0700000002', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        $nouveau->activate();

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_ACTIVE, $nouveau->fresh()->status);
        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $ancien->fresh()->status);
        $this->assertSame(
            1,
            $farmer->mobileMoneyNumbers()->where('status', FarmerMobileMoneyNumber::STATUS_ACTIVE)->count(),
            "Un producteur ne doit avoir qu'un seul numéro actif."
        );
    }

    /** Désactiver le numéro actif laisse le producteur sans aucun numéro actif. */
    public function test_desactiver_laisse_le_producteur_sans_numero_actif(): void
    {
        $farmer = Farmer::factory()->create();
        $number = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        $number->deactivate();

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $number->fresh()->status);
        $this->assertNull($farmer->fresh()->activeMobileMoneyNumber);
    }

    // ------------------------------------------------------------------------
    //  La modale Livewire : ce que voit et fait l'utilisateur
    // ------------------------------------------------------------------------

    /** La modale active un numéro et rafraîchit le tableau. */
    public function test_la_modale_active_un_numero(): void
    {
        $farmer = Farmer::factory()->create();
        $actif = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);
        $autre = $this->makeNumber($farmer, '0700000002', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $autre->id)
            ->assertEmitted('refreshList');

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_ACTIVE, $autre->fresh()->status);
        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $actif->fresh()->status);
    }

    /** La modale désactive le numéro actif. */
    public function test_la_modale_desactive_un_numero(): void
    {
        $farmer = Farmer::factory()->create();
        $actif = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $actif->id)
            ->assertEmitted('refreshList');

        $this->assertSame(FarmerMobileMoneyNumber::STATUS_INACTIVE, $actif->fresh()->status);
    }

    /** On ne peut pas activer le numéro d'un AUTRE producteur depuis cette modale. */
    public function test_on_ne_peut_pas_toucher_au_numero_d_un_autre_producteur(): void
    {
        $farmer = Farmer::factory()->create();
        $autreFarmer = Farmer::factory()->create();
        $numeroDeLAutre = $this->makeNumber($autreFarmer, '0700000009', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $numeroDeLAutre->id);
    }

    // ------------------------------------------------------------------------
    //  LA RÉGÉNÉRATION DE L'ARCHIVE ZIP DE LA DÉLÉGATION
    // ------------------------------------------------------------------------

    /**
     * ============================================================================
     *  POURQUOI CES TESTS EXISTENT
     * ============================================================================
     *
     * L'archive téléchargée par le mobile (/api/v1/farmers-archive) porte le
     * `receiver_reference` de chaque producteur : le numéro Mobile Money ACTIF
     * vers lequel l'argent doit partir. Changer le numéro actif sans refaire
     * l'archive laisse le mobile payer sur l'ANCIEN numéro.
     *
     * ⚠️ TOUS CES TESTS FONT Queue::fake(), ET CE N'EST PAS UN RÉFLEXE.
     * phpunit.xml impose QUEUE_CONNECTION=sync : un travail dispatché s'exécute
     * IMMÉDIATEMENT, dans le test. Sans Queue::fake(), chacun de ces tests
     * lancerait pour de vrai `zip:farmer` — parcours de tous les producteurs,
     * écriture d'un JSON et d'un ZIP sur le disque.
     *
     * ⚠️ CE QUE CES TESTS PROUVENT, ET CE QU'ILS NE PROUVENT PAS. Exécutés sur le
     * code d'AVANT, 4 des 7 sont rouges. Les trois « ne lance rien » passaient
     * déjà — évidemment, puisque rien n'était jamais dispatché. Ils ne prouvent
     * pas le correctif : ils protègent CONTRE lui, contre le risque que le
     * nouveau code régénère l'archive quand il ne faut pas.
     */

    /** Un département rattaché à une délégation, tel que zip:farmer sait le résoudre. */
    private function makeDepartement(string $nom, string $delegationId): void
    {
        DB::table('departements')->insert([
            'name' => $nom,
            'delegation_id' => $delegationId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /** Désactiver le numéro actif relance l'archive de la délégation du producteur. */
    public function test_desactiver_un_numero_relance_l_archive_de_la_delegation(): void
    {
        Queue::fake();
        $this->makeDepartement('ODIENNE', 'DLG-NORD');

        $farmer = Farmer::factory()->create(['departement' => 'ODIENNE']);
        $actif = $this->makeNumber($farmer, '0700000001', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $actif->id);

        Queue::assertPushed(StoreFarmerHashInRedisJob::class, function ($job) {
            // Le travail vise le département du PRODUCTEUR : c'est lui qui
            // détermine la délégation dont le fichier doit être refait.
            $this->assertSame('ODIENNE', $job->department);

            // ⚠️ Le délai n'est pas cosmétique : combiné à l'unicité par
            // délégation, il laisse le temps d'enchaîner plusieurs numéros sans
            // déclencher une régénération complète à chaque clic.
            $this->assertNotNull($job->delay, 'Le travail part sans délai : les rafales de clics ne seront pas absorbées.');

            return true;
        });
    }

    /** Activer un numéro la relance aussi : le receiver_reference change autant. */
    public function test_activer_un_numero_relance_aussi_l_archive(): void
    {
        Queue::fake();
        $this->makeDepartement('DIVO', 'DLG-SUD');

        $farmer = Farmer::factory()->create(['departement' => 'DIVO']);
        $inactif = $this->makeNumber($farmer, '0700000002', FarmerMobileMoneyNumber::STATUS_INACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $inactif->id);

        Queue::assertPushed(StoreFarmerHashInRedisJob::class);
    }

    /**
     * ⚠️ UNE ACTION QUI NE CHANGE RIEN NE DOIT RIEN RELANCER.
     *
     * activate() sort immédiatement si le numéro est déjà actif. Sans la
     * vérification d'état posée dans la modale, un double clic lancerait une
     * régénération intégrale de l'archive pour... aucun changement.
     */
    public function test_reactiver_un_numero_deja_actif_ne_relance_rien(): void
    {
        Queue::fake();
        $this->makeDepartement('GAGNOA', 'DLG-CENTRE');

        $farmer = Farmer::factory()->create(['departement' => 'GAGNOA']);
        $actif = $this->makeNumber($farmer, '0700000003', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('activate', $actif->id);

        Queue::assertNothingPushed();
    }

    /**
     * ⚠️ LA GARDE QUI ÉVITE UN TRAVAIL CONDAMNÉ À ÉCHOUER.
     *
     * `zip:farmer` fait `Departement::whereName(...)->first()->delegation_id`
     * SANS vérifier. Un département absent de la table tue donc la commande sur
     * un « Attempt to read property on null ». Comme on est dans une file
     * d'attente, l'utilisateur ne voit rien : il a juste un fichier qui ne se
     * met jamais à jour. Mieux vaut ne rien lancer et le journaliser.
     *
     * Ce cas n'est pas théorique : la table `departements` est VIDE en local.
     */
    public function test_un_departement_inconnu_de_la_table_ne_lance_aucun_travail(): void
    {
        Queue::fake();
        // Aucun appel à makeDepartement() : « NULLE PART » n'existe pas en base.

        $farmer = Farmer::factory()->create(['departement' => 'NULLE PART']);
        $actif = $this->makeNumber($farmer, '0700000004', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $actif->id);

        Queue::assertNothingPushed();
    }

    /** Un producteur sans département : rien à régénérer, rien à lancer. */
    public function test_un_producteur_sans_departement_ne_lance_aucun_travail(): void
    {
        Queue::fake();

        $farmer = Farmer::factory()->create(['departement' => null]);
        $actif = $this->makeNumber($farmer, '0700000005', FarmerMobileMoneyNumber::STATUS_ACTIVE);

        Livewire::test(MobileMoneyNumbers::class, ['farmer' => $farmer])
            ->call('deactivate', $actif->id);

        Queue::assertNothingPushed();
    }

    /**
     * ============================================================================
     *  ⚠️ L'UNICITÉ PORTE SUR LA DÉLÉGATION, PAS SUR LE DÉPARTEMENT
     * ============================================================================
     *
     * `zip:farmer` reçoit un département mais remonte aussitôt à sa délégation
     * régionale et produit UN SEUL fichier pour toute la délégation. Deux
     * départements différents de la même délégation déclenchent donc exactement
     * le même travail.
     *
     * Si la clé d'unicité était le département, une séance de nettoyage
     * touchant plusieurs départements d'une même délégation lancerait autant de
     * régénérations intégrales du même fichier. C'est ce que ce test fige.
     */
    public function test_deux_departements_d_une_meme_delegation_partagent_la_cle_d_unicite(): void
    {
        $this->makeDepartement('ODIENNE', 'DLG-NORD');
        $this->makeDepartement('BOUNDIALI', 'DLG-NORD');
        $this->makeDepartement('DIVO', 'DLG-SUD');

        $odienne = new StoreFarmerHashInRedisJob('ODIENNE');
        $boundiali = new StoreFarmerHashInRedisJob('BOUNDIALI');
        $divo = new StoreFarmerHashInRedisJob('DIVO');

        $this->assertSame('DLG-NORD', $odienne->uniqueId());

        $this->assertSame(
            $odienne->uniqueId(),
            $boundiali->uniqueId(),
            'Deux départements de la même délégation doivent partager la clé : sinon le même fichier est régénéré deux fois.'
        );

        $this->assertNotSame(
            $odienne->uniqueId(),
            $divo->uniqueId(),
            'Deux délégations distinctes ne doivent PAS se bloquer mutuellement.'
        );
    }

    /**
     * Le repli quand la délégation ne se résout pas : on déduplique sur le nom du
     * département, moins finement, plutôt que pas du tout.
     */
    public function test_la_cle_d_unicite_se_replie_sur_le_departement_si_la_delegation_est_inconnue(): void
    {
        $job = new StoreFarmerHashInRedisJob('DEPARTEMENT INCONNU');

        $this->assertSame('DEPARTEMENT INCONNU', $job->uniqueId());
    }
}
