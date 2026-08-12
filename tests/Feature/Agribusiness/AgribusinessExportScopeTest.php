<?php

namespace Tests\Feature\Agribusiness;

use App\Jobs\ExportAgribusinessDataJob;
use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * ============================================================================
 *  QUI EXPORTE QUELLES COOPÉRATIVES
 * ============================================================================
 *
 * L'extraction Excel des coopératives est un fichier ENVOYÉ PAR MAIL. Une fois
 * parti, il ne se rattrape pas : c'est la raison pour laquelle son périmètre
 * mérite des tests à lui, séparés de ceux de l'écran.
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ DEUX PROFILS DE SUPERVISION QU'IL NE FAUT PAS CONFONDRE
 * ----------------------------------------------------------------------------
 *
 *      CONSEIL     = le Conseil du Café-Cacao. Périmètre NATIONAL : il exporte
 *                    TOUTES les coopératives du pays.
 *      DELEGATION  = une délégation régionale. Périmètre RÉGIONAL : elle
 *                    n'exporte que les coopératives de SA délégation.
 *
 * Les deux se ressemblent beaucoup dans le code — même allure de profil
 * superviseur, tous deux ouvrent le tableau de bord d'une coopérative
 * (AgribusinessTable::columns() les traite d'ailleurs ensemble pour cela) — et
 * c'est exactement ce qui rend la confusion facile. Elle a déjà eu lieu : CONSEIL
 * a été ajouté par erreur à la liste des profils régionaux, ce qui privait le
 * Conseil de la quasi-totalité de son export. D'où ces tests.
 *
 * ----------------------------------------------------------------------------
 *  LE PÉRIMÈTRE COMPLET
 * ----------------------------------------------------------------------------
 *
 *      profil                  à l'écran              dans le fichier
 *      ---------------------------------------------------------------
 *      ADMIN / DEV / PANELYS   tout                   tout
 *      CONSEIL                 (voir plus bas)        tout
 *      DELEGATION              sa délégation          sa délégation
 *      COOPERATIVE / ADG       toute sa délégation    sa seule coopérative
 *
 * La dernière ligne diverge : le fichier est plus RESTRICTIF que l'écran pour les
 * profils coopérative. C'est volontaire — les aligner donnerait à ces profils un
 * fichier contenant les coopératives de leurs voisines.
 */
class AgribusinessExportScopeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Une coopérative exportable.
     *
     * ⚠️ La référence commence par « SC » : c'est ce préfixe, et lui seul, qui
     * distingue une coopérative d'un ACHETEUR dans la même table. La factory
     * produit « AGB… » par défaut, ce qui la rendrait invisible de l'export — et
     * le test vert pour la mauvaise raison.
     */
    private function cooperative(string $reference, ?Delegation $delegation = null): Agribusiness
    {
        return Agribusiness::factory()->create([
            'reference' => $reference,
            'delegation_id' => optional($delegation)->id,
        ]);
    }

    /**
     * Les références que le job exporterait pour cet utilisateur.
     *
     * On interroge la requête du job, sans exécuter handle() : celui-ci fabrique
     * un fichier Excel et ENVOIE UN MAIL. Ce qu'on veut vérifier ici, c'est le
     * périmètre, pas la plomberie d'envoi.
     */
    private function referencesExportees(User $user): array
    {
        $job = new ExportAgribusinessDataJob(
            ['userId' => $user->id, 'user_type' => $user->type],
            'destinataire@example.test',
            'extraction-de-test'
        );

        return $job->query()->pluck('reference')->all();
    }

    /** Le décor commun : deux délégations, trois coopératives, un acheteur. */
    private function decor(): array
    {
        $nord = Delegation::factory()->create(['delegation_name' => 'NORD']);
        $sud = Delegation::factory()->create(['delegation_name' => 'SUD']);

        $coopA = $this->cooperative('SCNORD1', $nord);
        $this->cooperative('SCNORD2', $nord);
        $this->cooperative('SCSUD1', $sud);

        // Un acheteur : même table, référence sans le préfixe « SC ».
        $this->cooperative('BUY0001', $nord);

        return [$nord, $sud, $coopA];
    }

    // ------------------------------------------------------------------------
    // LES PÉRIMÈTRES QUI NE CHANGENT PAS
    // ------------------------------------------------------------------------

    /** Les acheteurs ne sont jamais exportés, quel que soit le profil. */
    public function test_les_acheteurs_ne_sont_jamais_exportes(): void
    {
        $this->decor();

        $user = User::factory()->create(['type' => 'PANELYS']);

        $this->assertNotContains('BUY0001', $this->referencesExportees($user));
    }

    /** Une délégation n'exporte que les coopératives de sa délégation. */
    public function test_une_delegation_n_exporte_que_sa_delegation(): void
    {
        [$nord] = $this->decor();

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => $nord->id]);

        $exportees = $this->referencesExportees($agent);

        $this->assertContains('SCNORD1', $exportees);
        $this->assertContains('SCNORD2', $exportees);
        $this->assertNotContains('SCSUD1', $exportees);
    }

    /**
     * ⚠️ UN PROFIL COOPÉRATIVE N'EXPORTE QUE SA PROPRE COOPÉRATIVE.
     *
     * C'est PLUS RESTRICTIF que ce qu'il voit à l'écran, où il voit toute sa
     * délégation. On le fige tel quel : resserrer n'expose personne, et élargir
     * l'export pour « faire pareil que l'écran » donnerait à ces profils un
     * fichier contenant les coopératives de leurs voisines. Ce serait un
     * élargissement d'accès déguisé en cohérence.
     */
    public function test_un_profil_cooperative_n_exporte_que_sa_propre_cooperative(): void
    {
        [$nord, , $coopA] = $this->decor();

        foreach (['COOPERATIVE', 'COOPERATIVE-SUPERVISEUR', 'ADG'] as $type) {
            $user = User::factory()->create([
                'type' => $type,
                'agribusiness_id' => $coopA->id,
                'delegation_id' => $nord->id,
            ]);

            $this->assertSame(
                ['SCNORD1'],
                $this->referencesExportees($user),
                "Le profil {$type} n'exporte pas exactement sa propre coopérative."
            );
        }
    }

    /** Un profil global exporte toutes les coopératives. */
    public function test_un_profil_global_exporte_toutes_les_cooperatives(): void
    {
        $this->decor();

        $user = User::factory()->create(['type' => 'PANELYS']);

        $exportees = $this->referencesExportees($user);

        $this->assertContains('SCNORD1', $exportees);
        $this->assertContains('SCNORD2', $exportees);
        $this->assertContains('SCSUD1', $exportees);
    }

    // ------------------------------------------------------------------------
    // LE PROFIL NATIONAL QU'IL NE FAUT PAS BORNER
    // ------------------------------------------------------------------------

    /**
     * ⚠️ LE CONSEIL DU CAFÉ-CACAO EXPORTE TOUT LE PAYS. C'EST LA RÈGLE MÉTIER.
     *
     * Ce test existe parce que l'erreur inverse a été commise : CONSEIL a été
     * rangé parmi les profils régionaux, aux côtés de DELEGATION, sur la seule
     * base de leur ressemblance dans le code. Le Conseil s'est alors retrouvé
     * avec un export réduit à une délégation — c'est-à-dire à presque rien.
     *
     * ⚠️ Ne pas « corriger » ce test en le rapprochant de celui de DELEGATION :
     * les deux profils se ressemblent, mais leur ÉTENDUE est l'inverse l'une de
     * l'autre. C'est précisément ce que ce test garde.
     */
    public function test_un_profil_conseil_exporte_toutes_les_cooperatives(): void
    {
        [$nord] = $this->decor();

        // Rattaché à une délégation, et pourtant NON borné à elle : le
        // rattachement d'un profil national ne réduit pas son périmètre.
        $conseil = User::factory()->create(['type' => 'CONSEIL', 'delegation_id' => $nord->id]);

        $exportees = $this->referencesExportees($conseil);

        $this->assertContains('SCNORD1', $exportees);
        $this->assertContains('SCNORD2', $exportees);
        $this->assertContains('SCSUD1', $exportees);
    }

    /**
     * ⚠️ ET LE PROFIL RÉGIONAL, LUI, FERME QUAND IL NE SAIT PAS RÉPONDRE.
     *
     * Un compte DELEGATION sans délégation rattachée n'exporte RIEN. C'est
     * l'autre moitié de la distinction : pour un profil dont le périmètre est
     * censé être RESTREINT, ne pas savoir le calculer ne vaut pas permission de
     * tout voir. Un profil national, lui, n'a rien à calculer.
     */
    public function test_une_delegation_sans_delegation_rattachee_n_exporte_rien(): void
    {
        $this->decor();

        $agent = User::factory()->create(['type' => 'DELEGATION', 'delegation_id' => null]);

        $this->assertSame([], $this->referencesExportees($agent));
    }
}
