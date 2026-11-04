<?php

namespace Tests\Feature\Mcp;

use App\Http\Livewire\Mcp\ProposalReview;
use App\Models\McpProposal;
use App\Services\Mcp\RedisKeys;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Les clés Redis des chargements et des achats : lecture, proposition,
 * confirmation dans le back-office — et surtout LE PRÉFIXE LARAVEL, vérifié en
 * relisant Redis SANS la façade (rawCommand n'ajoute aucun préfixe).
 *
 * Tourne sur le Redis local (comme RetraitScellesTest) ; chaque test utilise des
 * clés uniques et les efface à la fin.
 */
class McpRedisTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    private string $ref;
    private array $keys = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
        $this->ref = 'TEST-MCP-' . Str::upper(Str::random(8));
    }

    protected function tearDown(): void
    {
        foreach ($this->keys as $key) {
            Redis::del($key);
        }
        parent::tearDown();
    }

    private function chargementSet(array $codes): string
    {
        $key = 'chrg:' . $this->ref;
        $this->keys[] = $key;
        foreach ($codes as $code) {
            Redis::zadd($key, $code, $code);
        }

        return $key;
    }

    /** Existe-t-elle sous ce nom EXACT dans Redis (sans que la façade ajoute rien) ? */
    private function rawExists(string $physicalKey): bool
    {
        return (int) Redis::connection()->client()->rawCommand('EXISTS', $physicalKey) === 1;
    }

    private function callTool(string $tool, array $arguments): array
    {
        return $this->postJson('/mcp', $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments]))
            ->assertOk()
            ->json('result');
    }

    public function test_la_cle_physique_porte_le_prefixe_laravel_une_seule_fois()
    {
        $this->chargementSet(['07242500000001']);
        $keys = app(RedisKeys::class);
        $physical = $keys->physicalKey('chrg:' . $this->ref);

        $this->assertSame(RedisKeys::prefix() . 'chrg:' . $this->ref, $physical);
        $this->assertTrue($this->rawExists($physical), 'la clé doit exister sous son nom préfixé');
        if (RedisKeys::prefix() !== '') {
            $this->assertFalse($this->rawExists('chrg:' . $this->ref), 'pas de copie sans préfixe');
            $this->assertFalse($this->rawExists(RedisKeys::prefix() . $physical), 'pas de double préfixe');
        }
    }

    public function test_redis_inspect_dit_quels_scelles_sont_dans_le_chargement()
    {
        $this->chargementSet(['07242500000001', '07242500000002']);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $result = $this->callTool('redis_inspect', [
            'family' => 'chargement', 'id' => $this->ref, 'members' => ['07242500000001', '07242500000099'],
        ]);
        $state = json_decode($result['content'][0]['text'], true);

        $this->assertFalse($result['isError']);
        $this->assertSame('zset', $state['type']);
        $this->assertSame(2, $state['size']);
        $this->assertSame(RedisKeys::prefix() . 'chrg:' . $this->ref, $state['physical_key']);
        $this->assertSame(['07242500000001'], $state['members_present']);
        $this->assertSame(['07242500000099'], $state['members_absent']);
        $this->assertSame('no chargement with this reference in the database', $state['context']['warning']);
    }

    /** @dataProvider identifiantsRefuses */
    public function test_pas_de_cle_libre_ni_de_motif($family, $id)
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->assertTrue($this->callTool('redis_inspect', ['family' => $family, 'id' => $id])['isError']);
    }

    public function identifiantsRefuses(): array
    {
        return [
            'famille inconnue' => ['session', 'abc'],
            'joker' => ['chargement', '*'],
            'espace (2e argument)' => ['chargement', 'R1 other'],
            'hash mal formé' => ['purchase_hash', 'deadbeef00'],
            'id utilisateur non uuid' => ['magasin', '../x'],
        ];
    }

    public function test_proposer_ne_change_rien_et_rend_le_lien_de_confirmation()
    {
        $key = $this->chargementSet(['07242500000001', '07242500000002']);
        $this->actingAsMcp($this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE]), $this->mcpClient());

        $result = $this->callTool('propose_redis_change', [
            'summary' => 'Retirer un sac resté dans le chargement',
            'operations' => [['family' => 'chargement', 'id' => $this->ref, 'action' => 'remove_members', 'members' => ['07242500000001']]],
        ]);
        $payload = json_decode($result['content'][0]['text'], true);

        $this->assertFalse($result['isError']);
        $this->assertSame('https://setbc.test/mcp/propositions/' . $payload['proposal_id'], $payload['confirm_url']);
        $this->assertSame(2, (int) Redis::zcard($key), 'rien ne doit être retiré à la proposition');
        $this->assertDatabaseHas('mcp_logs', ['tool' => 'propose_redis_change', 'proposal_id' => $payload['proposal_id']]);
    }

    public function test_sans_mcp_proposer_l_outil_n_existe_pas()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->postJson('/mcp', $this->rpc('tools/call', ['name' => 'propose_redis_change', 'arguments' => []]))
            ->assertJsonPath('error.message', 'Unknown tool: propose_redis_change');
    }

    public function test_l_auteur_confirme_et_le_scelle_quitte_la_vraie_cle()
    {
        $this->chargementSet(['07242500000001', '07242500000002']);
        $user = $this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE, McpAccess::CONFIRM]);
        $proposal = app(\App\Services\Mcp\ProposalService::class)->proposeRedis($user, [
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'remove_members', 'members' => ['07242500000001']],
        ], 'Retirer un sac');

        $this->actingAs($user, 'web');
        $this->get('/mcp/propositions/' . $proposal->id)->assertOk()->assertSee(RedisKeys::prefix() . 'chrg:' . $this->ref);

        Livewire::test(ProposalReview::class, ['proposalId' => $proposal->id])
            ->call('confirm')
            ->assertSet('message', 'Correction appliquée.');

        $this->assertSame(['07242500000002'], Redis::zrange('chrg:' . $this->ref, 0, -1));
        $this->assertSame(McpProposal::CONFIRMED, $proposal->fresh()->status);
        $this->assertSame(1, $proposal->fresh()->result['operations'][0]['done']);
        $this->assertDatabaseHas('mcp_logs', ['event' => 'proposal.confirm', 'proposal_id' => $proposal->id, 'is_error' => false]);
    }

    public function test_supprimer_un_verrou_hash_qui_bloque_un_achat()
    {
        $hash = substr(md5(uniqid()), 0, 8);
        $this->keys[] = 'hash:' . $hash;
        Redis::set('hash:' . $hash, 'processed');
        $user = $this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE, McpAccess::CONFIRM]);

        $proposal = app(\App\Services\Mcp\ProposalService::class)->proposeRedis($user, [
            ['family' => 'purchase_hash', 'id' => $hash, 'action' => 'delete_key'],
        ], 'Débloquer la ressaisie de l\'achat');

        $this->actingAs($user, 'web');
        Livewire::test(ProposalReview::class, ['proposalId' => $proposal->id])->call('confirm');

        $this->assertFalse($this->rawExists(RedisKeys::prefix() . 'hash:' . $hash));
    }

    public function test_si_l_etat_a_change_rien_n_est_execute()
    {
        $key = $this->chargementSet(['07242500000001', '07242500000002']);
        $user = $this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE, McpAccess::CONFIRM]);
        $proposal = app(\App\Services\Mcp\ProposalService::class)->proposeRedis($user, [
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'delete_key'],
        ], 'Vider la clé');

        Redis::zadd($key, '07242500000003', '07242500000003'); // un sac scanné entre-temps

        $this->actingAs($user, 'web');
        Livewire::test(ProposalReview::class, ['proposalId' => $proposal->id])->call('confirm');

        $this->assertSame(3, (int) Redis::zcard($key));
        $this->assertSame(McpProposal::MISMATCH, $proposal->fresh()->status);
    }

    public function test_seul_l_auteur_avec_mcp_confirmer_peut_decider()
    {
        $this->chargementSet(['07242500000001']);
        $auteur = $this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE]); // sans CONFIRMER
        $autre = $this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE, McpAccess::CONFIRM]);
        $proposal = app(\App\Services\Mcp\ProposalService::class)->proposeRedis($auteur, [
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'delete_key'],
        ], 'Vider la clé');

        $this->actingAs($autre, 'web');
        $this->get('/mcp/propositions/' . $proposal->id)->assertForbidden();

        $this->actingAs($auteur, 'web');
        $this->get('/mcp/propositions/' . $proposal->id)->assertOk()->assertDontSee('Confirmer</button>', false);
        Livewire::test(ProposalReview::class, ['proposalId' => $proposal->id])->call('confirm')->assertForbidden();

        $this->assertTrue($this->rawExists(RedisKeys::prefix() . 'chrg:' . $this->ref));
    }

    public function test_une_proposition_ne_se_confirme_qu_une_fois_et_pas_apres_expiration()
    {
        $this->chargementSet(['07242500000001', '07242500000002']);
        $user = $this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE, McpAccess::CONFIRM]);
        $service = app(\App\Services\Mcp\ProposalService::class);
        $proposal = $service->proposeRedis($user, [
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'remove_members', 'members' => ['07242500000001']],
        ], 'Retirer un sac');

        $this->actingAs($user, 'web');
        $component = Livewire::test(ProposalReview::class, ['proposalId' => $proposal->id]);
        $component->call('confirm');
        $component->call('confirm')->assertSet('message', fn ($m) => str_contains($m, 'plus en attente'));

        $expiree = $service->proposeRedis($user, [
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'delete_key'],
        ], 'Vider la clé');
        McpProposal::whereKey($expiree->id)->update(['expires_at' => now()->subMinute()]);

        Livewire::test(ProposalReview::class, ['proposalId' => $expiree->id])->call('confirm');
        $this->assertSame(1, (int) Redis::zcard('chrg:' . $this->ref));
    }

    public function test_deux_operations_sur_la_meme_cle_refusees()
    {
        $this->chargementSet(['07242500000001']);
        $this->expectException(\InvalidArgumentException::class);

        app(\App\Services\Mcp\ProposalService::class)->proposeRedis($this->mcpUser(), [
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'remove_members', 'members' => ['07242500000001']],
            ['family' => 'chargement', 'id' => $this->ref, 'action' => 'delete_key'],
        ], 'Doublon');
    }
}
