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
 *  ⚠️ L'EXPORT ET L'ÉCRAN N'ONT JAMAIS EU LE MÊME PÉRIMÈTRE
 * ----------------------------------------------------------------------------
 *
 * Ce n'est pas une subtilité d'implémentation, c'est visible par l'utilisateur :
 *
 *      profil                  à l'écran              dans le fichier
 *      ---------------------------------------------------------------
 *      ADMIN / DEV / PANELYS   tout                   tout
 *      DELEGATION              sa délégation          sa délégation
 *      COOPERATIVE / ADG       toute sa délégation    sa seule coopérative
 *      CONSEIL                 sa délégation          TOUTES les coopératives
 *
 * Les deux dernières lignes divergent. Celle des profils coopérative est plus
 * RESTRICTIVE dans le fichier que sur l'écran : gênant, mais sans risque. Celle
 * du profil CONSEIL est l'inverse — le fichier contenait des coopératives que
 * son destinataire ne peut pas voir à l'écran.
 *
 * ----------------------------------------------------------------------------
 *  CE QUE CES TESTS FONT, ET DANS QUEL ORDRE
 * ----------------------------------------------------------------------------
 *
 * Ils ont d'abord été écrits pour FIGER l'existant, avant toute modification —
 * y compris le cas CONSEIL, écrit tel qu'il se comportait. Le test correspondant
 * a ensuite été retourné en même temps que le correctif, et il porte la mention
 * qui l'explique. Les autres n'ont pas bougé d'un caractère : c'est ce qui
 * prouve qu'on n'a resserré QUE ce qu'on voulait resserrer.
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
    // LE PÉRIMÈTRE QU'ON A RESSERRÉ
    // ------------------------------------------------------------------------

    /**
     * 🔐 UN PROFIL CONSEIL EXPORTAIT TOUTES LES COOPÉRATIVES DU PAYS.
     *
     * Il n'apparaissait dans aucune branche du filtre, et tombait donc dans le
     * cas « aucune restriction ». À l'écran, ce même profil est pourtant borné à
     * sa délégation : le fichier contenait des coopératives que son destinataire
     * ne peut pas consulter — et un fichier envoyé par mail ne se rattrape pas.
     *
     * ⚠️ CE TEST ÉCHOUAIT AVANT LE CORRECTIF, et c'est volontaire : on ne
     * caractérise pas une fuite, on la corrige. Il ne fige donc pas l'existant
     * mais le comportement attendu.
     *
     * Le correctif ne fait que RESSERRER : aucun profil ne gagne d'accès.
     */
    public function test_un_profil_conseil_n_exporte_que_sa_delegation(): void
    {
        [$nord] = $this->decor();

        $conseil = User::factory()->create(['type' => 'CONSEIL', 'delegation_id' => $nord->id]);

        $exportees = $this->referencesExportees($conseil);

        $this->assertContains('SCNORD1', $exportees);
        $this->assertContains('SCNORD2', $exportees);
        $this->assertNotContains('SCSUD1', $exportees);
    }

    /**
     * 🔐 ET S'IL N'A AUCUNE DÉLÉGATION, IL N'EXPORTE RIEN.
     *
     * Un cloisonnement qui ne sait pas répondre doit FERMER, jamais s'ouvrir
     * « par défaut ». Sans cette règle, le correctif précédent se contournerait
     * tout seul : il suffirait d'un compte CONSEIL sans délégation rattachée
     * pour retrouver l'export complet.
     */
    public function test_un_profil_conseil_sans_delegation_n_exporte_rien(): void
    {
        $this->decor();

        $conseil = User::factory()->create(['type' => 'CONSEIL', 'delegation_id' => null]);

        $this->assertSame([], $this->referencesExportees($conseil));
    }
}
