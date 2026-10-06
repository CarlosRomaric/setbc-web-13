<?php

namespace Tests\Feature\Rechargement;

use App\Models\Agribusiness;
use App\Models\Delegation;
use App\Models\Rechargement;
use App\Models\User;
use App\Services\Rechargement\RelancerRechargement;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * ============================================================================
 *  REJOUER UNE DEMANDE SANS JAMAIS L'ENVOYER DEUX FOIS
 * ============================================================================
 *
 * La relance touche à de l'argent : elle approvisionne le compte d'une
 * coopérative. Ce fichier protège donc d'abord contre ce qu'il ne faut JAMAIS
 * faire, et seulement ensuite contre ce qu'il faut faire.
 *
 * ⚠️ LES TROIS INTERDITS, CHACUN AVEC SON TEST :
 *   1. rejouer une demande déjà transmise — ce serait un second
 *      approvisionnement du même montant ;
 *   2. régénérer la référence — c'est elle qui permet à Panelys de reconnaître
 *      un doublon ; en tirer une nouvelle transformerait la protection en
 *      compteur ;
 *   3. envoyer quand le barème est indisponible — la demande n'arriverait pas,
 *      et l'utilisateur cliquerait sans fin.
 *
 * La passerelle est simulée : aucun appel réseau ne part de ce fichier.
 */
class RelancerRechargementTest extends TestCase
{
    use DatabaseTransactions;

    private User $demandeur;

    protected function setUp(): void
    {
        parent::setUp();

        $delegation = Delegation::factory()->create();
        $cooperative = Agribusiness::factory()->forDelegation($delegation)->create(['pos_id' => '3942']);

        $this->demandeur = User::factory()->coop($cooperative)->create([
            'username_panelys' => '2250554582616',
        ]);
    }

    /** Le cas nominal : la passerelle répond, la demande part, la ligne est marquée transmise. */
    public function test_une_demande_non_transmise_est_representee_a_push(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $demande = $this->demandeNonTransmise();

        $issue = (new RelancerRechargement())->relancer($demande);

        $this->assertSame(RelancerRechargement::TRANSMISE, $issue);
        $this->assertTrue((bool) $demande->fresh()->push_transmitted);
        $this->assertSame('4729161586', $demande->fresh()->push_fees_code);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'doCoopProvision'));
    }

    /**
     * ⚠️ L'INTERDIT N° 1 : UNE DEMANDE DÉJÀ TRANSMISE NE SE REJOUE PAS.
     *
     * Le contrôle est fait DANS le service, et pas seulement à l'affichage du
     * bouton : un onglet laissé ouvert montre un état qui n'est plus celui de
     * la base, et une méthode Livewire publique est appelable depuis la console
     * du navigateur.
     */
    public function test_une_demande_deja_transmise_nest_jamais_rejouee(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $demande = $this->demandeNonTransmise(['push_transmitted' => true]);

        $issue = (new RelancerRechargement())->relancer($demande);

        $this->assertSame(RelancerRechargement::DEJA_TRANSMISE, $issue);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'doCoopProvision'));
    }

    /**
     * ⚠️ L'INTERDIT N° 2 : LA RÉFÉRENCE NE CHANGE PAS.
     *
     * C'est le « refpartner » chez Panelys, donc leur seul moyen de reconnaître
     * un doublon si nous envoyions deux fois. La régénérer à chaque relance
     * ferait de dix clics dix approvisionnements possibles.
     */
    public function test_la_reference_envoyee_est_celle_dorigine(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $demande = $this->demandeNonTransmise(['reference' => '1759512345']);

        (new RelancerRechargement())->relancer($demande);

        $this->assertSame('1759512345', $demande->fresh()->reference);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'doCoopProvision')) {
                return true;
            }

            return ($request->data()['refpartner'] ?? null) === '1759512345';
        });
    }

    /**
     * ⚠️ L'INTERDIT N° 3 : ON N'ENVOIE PAS DANS LE VIDE.
     *
     * Sans barème exploitable, la demande n'arriverait pas chez Panelys. La
     * relance s'arrête AVANT l'envoi — mais la tentative est comptée, car une
     * demande relancée dix fois sans succès est un signal en soi.
     */
    public function test_sans_bareme_exploitable_rien_nest_envoye(): void
    {
        $this->simulerLaPasserelle(['feesCode' => 'null', 'fees' => null]);
        $demande = $this->demandeNonTransmise();

        $issue = (new RelancerRechargement())->relancer($demande);

        $this->assertSame(RelancerRechargement::BAREME_INDISPONIBLE, $issue);
        $this->assertFalse((bool) $demande->fresh()->push_transmitted);
        // La soumission d'origine compte déjà pour une tentative : la relance
        // porte donc le compteur à deux, même sans rien avoir envoyé.
        $this->assertSame(2, (int) $demande->fresh()->push_attempts);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'doCoopProvision'));
    }

    /** Le montant rejoué est celui du DÉPÔT (supply_amount), pas « amount ». */
    public function test_le_montant_rejoue_est_celui_du_depot(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);
        $demande = $this->demandeNonTransmise([
            'amount' => 3990000,
            'supply_amount' => 4000000,
        ]);

        (new RelancerRechargement())->relancer($demande);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'doCoopProvision')) {
                return true;
            }

            return ($request->data()['amount'] ?? null) === '4000000';
        });
    }

    /** Le DTO reste aligné sur celui de la soumission : « origin » en fait partie. */
    public function test_le_dto_porte_les_memes_champs_que_la_soumission(): void
    {
        $this->simulerLaPasserelle(['feesCode' => '4729161586', 'fees' => 0]);

        (new RelancerRechargement())->relancer($this->demandeNonTransmise());

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), 'doCoopProvision')) {
                return true;
            }

            $attendus = [
                'posId', 'senderNumber', 'refpartner', 'uridocument',
                'channel', 'channelOption', 'libelle', 'comment', 'amount', 'origin',
            ];

            foreach ($attendus as $champ) {
                if (! array_key_exists($champ, $request->data())) {
                    return false;
                }
            }

            return $request->data()['origin'] === 'SETBC'
                && $request->data()['channel'] === 'PROVISIONNING_CHANNEL_BANK';
        });
    }

    /** Chaque tentative est comptée, qu'elle aboutisse ou non. */
    public function test_les_tentatives_sont_comptees(): void
    {
        $this->simulerLaPasserelle(['feesCode' => 'null', 'fees' => null]);
        $demande = $this->demandeNonTransmise(['push_attempts' => 1]);

        (new RelancerRechargement())->relancer($demande);
        (new RelancerRechargement())->relancer($demande);

        $this->assertSame(3, (int) $demande->fresh()->push_attempts);
    }

    /**
     * Le garde-fou de l'affichage : une demande dont l'issue n'a JAMAIS été
     * observée n'est pas relançable.
     *
     * ⚠️ C'EST CE QUI PROTÈGE TOUT L'HISTORIQUE. « push_transmitted » a pour
     * défaut 0 et le passé n'a jamais été renseigné : sans cette règle, une
     * demande d'il y a six mois, parfaitement traitée, afficherait le bouton et
     * approvisionnerait la coopérative une seconde fois.
     */
    public function test_une_demande_anterieure_a_la_fonctionnalite_nest_pas_relancable(): void
    {
        $ancienne = $this->demandeNonTransmise(['push_last_attempt_at' => null]);

        $this->assertFalse($ancienne->peutEtreRelancee());
    }

    /** Une demande dont on sait qu'elle n'est pas partie, elle, est relançable. */
    public function test_une_demande_observee_et_non_partie_est_relancable(): void
    {
        $demande = $this->demandeNonTransmise();

        $this->assertTrue($demande->peutEtreRelancee());
    }

    /** Une demande partie ne l'est pas. */
    public function test_une_demande_partie_nest_pas_relancable(): void
    {
        $demande = $this->demandeNonTransmise(['push_transmitted' => true]);

        $this->assertFalse($demande->peutEtreRelancee());
    }

    private function demandeNonTransmise(array $attributs = []): Rechargement
    {
        return Rechargement::create(array_merge([
            'reference' => '1759512345',
            'user_id' => $this->demandeur->id,
            'autor' => 'Moussa Coulibaly',
            'date' => now()->format('Y-m-d'),
            'title' => 'Approvisionnement bancaire',
            'amount' => 4000000,
            'supply_amount' => 4000000,
            'bank' => 'ECOBANK',
            'pj' => 'pj/justificatif.jpg',
            'status' => 'PENDING',
            'type' => 'BANQUE',
            'visible' => 1,
            'push_transmitted' => false,
            'push_attempts' => 1,
            'push_last_attempt_at' => now(),
        ], $attributs));
    }

    /**
     * La passerelle, dans la forme RÉELLE de ses réponses.
     *
     * ⚠️ « status » EST À false MÊME QUAND LE BARÈME EST BON : c'est « object »
     * qui porte l'information, jamais ce champ.
     */
    private function simulerLaPasserelle(?array $bareme): void
    {
        Http::fake([
            '*/api/users/signin' => Http::response(['access_token' => 'jeton-de-test', 'expires_in' => 3600]),
            '*calculateFeesByAccount*' => Http::response([
                'status' => false,
                'object' => $bareme,
            ]),
            '*getVirtualAccountSold*' => Http::response(['object' => [['number' => '645620328850']]]),
            '*picture-type/big*' => Http::response(['object' => [['name' => 'ECOBANK', 'rib' => 'CI0012345678']]]),
            '*doCoopProvision*' => Http::response(['status' => true, 'object' => ['reference' => 'PRV.123']]),
            '*' => Http::response(['object' => []]),
        ]);
    }
}
