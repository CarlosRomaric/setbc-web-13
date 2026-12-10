<?php

namespace Tests\Feature\Mcp;

use App\Console\Commands\McpSqlLogins;
use App\Models\McpLog;
use App\Services\Mcp\Sql\DataMap;
use App\Support\McpAccess;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * run_select et propose_write par /mcp. En local, la base de test est MySQL :
 * le compte « de lecture » est celui des tests, sans les contrôles propres à
 * SQL Server (serveur de production, droits du compte) — ceux-là et les
 * écritures se vérifient sur SQL Server (groupe sqlsrv, McpSqlServerTest).
 */
class McpSqlTest extends TestCase
{
    use DatabaseTransactions;
    use ActsAsMcpClient;

    protected function setUp(): void
    {
        parent::setUp();
        $this->enableMcp();

        $default = config('database.default');
        config([
            'mcp.sql.base_connection' => $default,
            'mcp.sql.logins.read' => ['username' => config("database.connections.{$default}.username"), 'password' => config("database.connections.{$default}.password")],
            'mcp.sql.logins.read_personal' => ['username' => config("database.connections.{$default}.username"), 'password' => config("database.connections.{$default}.password")],
            'mcp.sql.logins.write' => ['username' => config("database.connections.{$default}.username"), 'password' => config("database.connections.{$default}.password")],
        ]);
        foreach (['mcp_read', 'mcp_read_personal', 'mcp_write'] as $name) {
            DB::purge($name);
            config(["database.connections.{$name}" => null]);
        }
    }

    private function callTool(string $tool, array $arguments): array
    {
        return $this->postJson('/mcp', $this->rpc('tools/call', ['name' => $tool, 'arguments' => $arguments]))
            ->assertOk()
            ->json('result');
    }

    public function test_run_select_rend_colonnes_et_lignes_et_journalise()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());
        // Données déjà validées : la connexion MCP est distincte, elle ne voit pas
        // la transaction ouverte du test.
        $sql = 'SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE()';
        $expected = DB::selectOne($sql)->n;

        $result = $this->callTool('run_select', ['sql' => $sql]);

        $this->assertFalse($result['isError']);
        $payload = json_decode($result['content'][0]['text'], true);
        $this->assertSame(['n'], $payload['columns']);
        $this->assertEquals($expected, $payload['rows'][0][0]);
        $this->assertFalse($payload['truncated']);

        $log = McpLog::where('tool', 'run_select')->latest('id')->first();
        $this->assertSame(1, (int) $log->rows);
        $this->assertStringContainsString('SELECT COUNT(*) AS n FROM INFORMATION_SCHEMA.TABLES', $log->request);
    }

    public function test_run_select_plafonne_les_lignes()
    {
        config(['mcp.sql.max_rows' => 2]);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $payload = json_decode($this->callTool('run_select', ['sql' => 'SELECT TABLE_NAME FROM INFORMATION_SCHEMA.TABLES'])['content'][0]['text'], true);

        $this->assertCount(2, $payload['rows']);
        $this->assertTrue($payload['truncated']);
    }

    public function test_run_select_refuse_une_ecriture_et_le_dit_a_claude()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $result = $this->callTool('run_select', ['sql' => 'DELETE FROM permissions WHERE 1 = 0']);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('only SELECT', $result['content'][0]['text']);
    }

    public function test_donnees_personnelles_selon_la_permission()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());
        $refused = $this->callTool('run_select', ['sql' => 'SELECT TOP 1 phone FROM farmers']);
        $this->assertTrue($refused['isError']);
        $this->assertStringContainsString(McpAccess::PERSONAL_DATA, $refused['content'][0]['text']);

        $this->actingAsMcp($this->mcpUser([McpAccess::ACCESS, McpAccess::PERSONAL_DATA]), $this->mcpClient());
        $allowed = $this->callTool('run_select', ['sql' => 'SELECT phone FROM farmers LIMIT 1']);
        $this->assertFalse($allowed['isError'], $allowed['content'][0]['text']);
    }

    public function test_telescope_reserve_a_la_permission()
    {
        $sql = "SELECT COUNT(*) AS n FROM telescope_entries WHERE created_at >= '2026-11-04'";

        $this->actingAsMcp($this->mcpUser([McpAccess::ACCESS, McpAccess::PERSONAL_DATA]), $this->mcpClient());
        $refused = $this->callTool('run_select', ['sql' => $sql]);
        $this->assertTrue($refused['isError']);
        $this->assertStringContainsString(McpAccess::TELESCOPE, $refused['content'][0]['text']);

        $this->actingAsMcp($this->mcpUser([McpAccess::ACCESS, McpAccess::TELESCOPE]), $this->mcpClient());
        $allowed = $this->callTool('run_select', ['sql' => $sql]);
        $this->assertFalse($allowed['isError'], $allowed['content'][0]['text']);
    }

    public function test_sans_compte_sql_l_outil_le_dit_sans_retomber_sur_celui_de_l_application()
    {
        config(['mcp.sql.logins.read' => ['username' => null, 'password' => null]]);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $result = $this->callTool('run_select', ['sql' => 'SELECT 1 AS un']);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('not configured', $result['content'][0]['text']);
    }

    public function test_erreur_du_serveur_rendue_a_claude()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $result = $this->callTool('run_select', ['sql' => 'SELECT colonne_inexistante FROM permissions']);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('colonne_inexistante', $result['content'][0]['text']);
    }

    public function test_propose_write_demande_mcp_proposer_et_sql_server()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());
        $tools = array_column($this->postJson('/mcp', $this->rpc('tools/list'))->json('result.tools'), 'name');
        $this->assertContains('run_select', $tools);
        $this->assertNotContains('propose_write', $tools);

        $this->actingAsMcp($this->mcpUser([McpAccess::ACCESS, McpAccess::PROPOSE]), $this->mcpClient());
        $refused = $this->callTool('propose_write', ['statements' => ['DELETE FROM users WHERE id = 1'], 'summary' => 'Essai']);
        $this->assertTrue($refused['isError']);
        $this->assertStringContainsString('may not be changed', $refused['content'][0]['text']);

        $mysql = $this->callTool('propose_write', ['statements' => ["DELETE FROM sealeds WHERE code = 'nope'"], 'summary' => 'Essai']);
        $this->assertTrue($mysql['isError']);
        $this->assertStringContainsString('SQL Server', $mysql['content'][0]['text']);
    }

    public function test_le_script_des_comptes_reprend_toute_la_carte_des_donnees()
    {
        $script = app(McpSqlLogins::class)->script();

        foreach (DataMap::PERSONAL_COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertStringContainsString("DENY SELECT ON [setbc_ci].[{$table}] ([{$column}]) TO [setbc_mcp_lecture];", $script);
            }
        }
        foreach (DataMap::BLOCKED_TABLES as $table) {
            $this->assertStringContainsString("[setbc_ci].[{$table}] TO [setbc_mcp_lecture], [setbc_mcp_lecture_perso], [setbc_mcp_ecriture]", $script);
        }
        foreach (DataMap::WRITABLE_TABLES as $table) {
            $this->assertStringContainsString("GRANT INSERT, UPDATE, DELETE ON [setbc_ci].[{$table}] TO [setbc_mcp_ecriture];", $script);
        }
        $this->assertStringNotContainsString('PASSWORD = N\'', $script, 'aucun mot de passe dans le script');

        // Pentest V1 : lecture limitée à la liste blanche, plus de db_datareader.
        $this->assertStringNotContainsString('ADD MEMBER', $script);
        $this->assertStringContainsString('REVOKE SELECT ON SCHEMA::[setbc_ci]', $script);
        foreach (DataMap::READABLE_TABLES as $table) {
            $this->assertStringContainsString("GRANT SELECT ON [setbc_ci].[{$table}] TO [setbc_mcp_lecture], [setbc_mcp_lecture_perso], [setbc_mcp_ecriture];", $script);
        }
        foreach (DataMap::BLOCKED_TABLES as $table) {
            $this->assertStringNotContainsString("GRANT SELECT ON [setbc_ci].[{$table}]", $script);
        }
    }

    public function test_liste_blanche_coherente()
    {
        $this->assertSame([], array_values(array_intersect(DataMap::READABLE_TABLES, DataMap::BLOCKED_TABLES)));
        $this->assertSame([], array_values(array_intersect(DataMap::READABLE_TABLES, DataMap::TELESCOPE_TABLES)));
        foreach (DataMap::WRITABLE_TABLES as $table) {
            $this->assertContains($table, DataMap::READABLE_TABLES, "{$table} modifiable mais pas lisible");
        }
        foreach (array_keys(DataMap::PERSONAL_COLUMNS) as $table) {
            $this->assertContains($table, DataMap::READABLE_TABLES, "{$table} a des colonnes personnelles mais n'est pas listée");
        }
    }

    public function test_run_select_refuse_une_table_hors_liste_blanche_et_le_dit_a_claude()
    {
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $result = $this->callTool('run_select', ['sql' => 'SELECT COUNT(*) FROM action_events']);

        $this->assertTrue($result['isError']);
        $this->assertStringContainsString('action_events', $result['content'][0]['text']);
    }

    public function test_run_select_plafonne_les_requetes_par_heure()
    {
        config(['mcp.sql.queries_per_hour' => 2]);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->assertFalse($this->callTool('run_select', ['sql' => 'SELECT COUNT(*) FROM chargements'])['isError']);
        $this->assertFalse($this->callTool('run_select', ['sql' => 'SELECT COUNT(*) FROM chargements'])['isError']);
        $third = $this->callTool('run_select', ['sql' => 'SELECT COUNT(*) FROM chargements']);

        $this->assertTrue($third['isError']);
        $this->assertStringContainsString('queries per hour', $third['content'][0]['text']);
    }

    public function test_run_select_plafonne_le_volume_par_jour()
    {
        config(['mcp.sql.chars_per_day' => 10]);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $this->assertFalse($this->callTool('run_select', ['sql' => "SELECT REPEAT('x', 50) AS j"])['isError']);
        $second = $this->callTool('run_select', ['sql' => 'SELECT COUNT(*) FROM chargements']);

        $this->assertTrue($second['isError']);
        $this->assertStringContainsString('characters', $second['content'][0]['text']);
    }

    public function test_run_select_plafonne_les_lignes_par_jour()
    {
        config(['mcp.sql.rows_per_day' => 3]);
        $this->actingAsMcp($this->mcpUser(), $this->mcpClient());

        $first = $this->callTool('run_select', ['sql' => 'SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3']);
        $this->assertFalse($first['isError']);
        $second = $this->callTool('run_select', ['sql' => 'SELECT COUNT(*) FROM chargements']);

        $this->assertTrue($second['isError']);
        $this->assertStringContainsString('rows per day', $second['content'][0]['text']);
    }
}
