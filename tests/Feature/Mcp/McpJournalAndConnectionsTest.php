<?php

namespace Tests\Feature\Mcp;

use App\Http\Livewire\Mcp\Connections;
use App\Http\Livewire\Mcp\Journal;
use App\Models\McpLog;
use App\Services\Mcp\McpLogger;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Le journal en ajout seul, le masquage des secrets OAuth, et les pages du
 * back-office (qui voit quoi, qui retire quoi).
 */
class McpJournalAndConnectionsTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();
    }

    public function test_une_ligne_du_journal_ne_se_modifie_ni_ne_s_efface()
    {
        $log = app(McpLogger::class)->record(Request::create('/mcp'), 'rpc');

        try {
            $log->update(['event' => 'autre']);
            $this->fail('update aurait dû être refusé');
        } catch (LogicException $e) {
        }

        $this->expectException(LogicException::class);
        $log->delete();
    }

    public function test_les_secrets_oauth_sont_masques_mais_pas_le_contenu_mcp()
    {
        $logger = app(McpLogger::class);

        $oauth = $logger->encode(['access_token' => 'abc', 'refresh_token' => 'def', 'nested' => ['code' => 'xyz'], 'scope' => 'mcp'], true);
        $this->assertStringNotContainsString('abc', $oauth);
        $this->assertStringNotContainsString('def', $oauth);
        $this->assertStringNotContainsString('xyz', $oauth);
        $this->assertStringContainsString('"scope":"mcp"', $oauth);

        // Dans /mcp, « code » est un code d'erreur JSON-RPC ou sealeds.code : gardé.
        $rpc = '{"error":{"code":-32601},"rows":[{"code":"SC100778"}]}';
        $this->assertSame($rpc, $logger->encode($rpc));
    }

    public function test_journal_reserve_a_mcp_journal()
    {
        $this->actingAs($this->mcpUser(), 'web');
        $this->get(route('backend.mcp.journal'))->assertForbidden();

        $this->actingAs($this->mcpUser([McpAccess::JOURNAL]), 'web');
        $this->get(route('backend.mcp.journal'))->assertOk();
    }

    public function test_le_journal_montre_demande_et_reponse_au_clic()
    {
        $log = app(McpLogger::class)->record(Request::create('/mcp'), 'rpc', [
            'tool' => 'setbc_guide',
            'request' => '{"demande":"QUESTION-TEMOIN"}',
            'response' => '{"reponse":"REPONSE-TEMOIN"}',
        ]);
        $this->actingAs($this->mcpUser([McpAccess::JOURNAL]), 'web');

        Livewire::test(Journal::class)
            ->assertDontSee('REPONSE-TEMOIN')
            ->call('open', $log->id)
            ->assertSee('QUESTION-TEMOIN')
            ->assertSee('REPONSE-TEMOIN');
    }

    public function test_chacun_ne_retire_que_ses_connexions()
    {
        $clientId = $this->mcpClient();
        $moi = $this->mcpUser();
        $autre = $this->mcpUser();
        $tokenAutre = $this->token($clientId, (string) $autre->getKey());
        $tokenMoi = $this->token($clientId, (string) $moi->getKey());

        $this->actingAs($moi, 'web');

        Livewire::test(Connections::class)
            ->call('revoke', $clientId, (string) $autre->getKey())
            ->assertForbidden();
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $tokenAutre)->value('revoked'));

        Livewire::test(Connections::class)->call('revoke', $clientId, (string) $moi->getKey());
        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $tokenMoi)->value('revoked'));
        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $tokenMoi)->value('revoked'));
        $this->assertDatabaseHas('mcp_logs', ['event' => 'connection.revoke', 'user_id' => (string) $moi->getKey()]);
    }

    public function test_mcp_expire_tokens_revoque_les_vieux_jetons_mcp_seulement()
    {
        $clientId = $this->mcpClient();
        $user = (string) $this->mcpUser()->getKey();
        $vieux = $this->token($clientId, $user, now()->subHours(2));
        $recent = $this->token($clientId, $user, now()->subMinutes(5));
        $mobile = $this->token('client-mobile', $user, now()->subHours(2));

        $this->artisan('mcp:expire-tokens')->assertExitCode(0);

        $this->assertTrue((bool) DB::table('oauth_access_tokens')->where('id', $vieux)->value('revoked'));
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $recent)->value('revoked'));
        $this->assertFalse((bool) DB::table('oauth_access_tokens')->where('id', $mobile)->value('revoked'));
        // Client jamais autorisé (last_authorized_at vide) : renouvellement révoqué aussi.
        $this->assertTrue((bool) DB::table('oauth_refresh_tokens')->where('access_token_id', $recent)->value('revoked'));
    }

    private function token(string $clientId, string $userId, $createdAt = null): string
    {
        $id = 'tok' . uniqid();
        DB::table('oauth_access_tokens')->insert([
            'id' => $id, 'user_id' => $userId, 'client_id' => $clientId, 'name' => null,
            'scopes' => '["mcp"]', 'revoked' => false,
            'created_at' => $createdAt ?? now(), 'updated_at' => $createdAt ?? now(), 'expires_at' => now()->addYear(),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => 'ref' . uniqid(), 'access_token_id' => $id, 'revoked' => false, 'expires_at' => now()->addYear(),
        ]);

        return $id;
    }
}
