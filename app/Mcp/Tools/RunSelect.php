<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\User;
use App\Services\Mcp\Sql\SqlFailed;
use App\Services\Mcp\Sql\SqlReader;
use App\Services\Mcp\Sql\SqlRefused;
use App\Services\Mcp\Sql\SqlUnavailable;
use App\Support\McpAccess;

/**
 * Une lecture libre sur la base SETBC, par le compte SQL de lecture du serveur
 * MCP (voir SqlReader pour les garde-fous). Description reprise de
 * agent/tools.py du serveur du Mac mini.
 */
class RunSelect implements Tool
{
    private SqlReader $reader;

    public function __construct(SqlReader $reader)
    {
        $this->reader = $reader;
    }

    public function name(): string
    {
        return 'run_select';
    }

    public function description(): string
    {
        return 'Run one read-only T-SQL SELECT on the SETBC database (SQL Server, schema setbc_ci) and return the columns '
            . 'and rows as JSON. Writes, several statements, other databases or servers and lock hints are refused. '
            . 'At most ' . config('mcp.sql.max_rows') . " rows come back; 'truncated' tells you when there were more, so "
            . 'aggregate (COUNT, SUM, GROUP BY) instead of listing. Queries are cancelled after '
            . config('mcp.sql.query_timeout') . ' s. Personal columns (names, phones, GPS…) need the '
            . McpAccess::PERSONAL_DATA . ' permission. The Telescope tables (telescope_entries: uuid, batch_id, '
            . 'family_hash, type, content JSON, created_at; telescope_entries_tags: entry_uuid, tag) need the '
            . McpAccess::TELESCOPE . ' permission and a lower bound on created_at (the table is about 500 GB); '
            . 'secrets inside content are masked. Only the SETBC business tables can be read (accounts secrets, tokens, '
            . 'codes, Nova history and technical tables are refused), and each user may run at most '
            . config('mcp.sql.queries_per_hour') . ' queries per hour and read ' . config('mcp.sql.rows_per_day')
            . ' rows (' . config('mcp.sql.chars_per_day') . ' characters of results) per day. Read setbc_guide first for the business rules.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'sql' => ['type' => 'string', 'description' => 'One SELECT statement (T-SQL).'],
            ],
            'required' => ['sql'],
            'additionalProperties' => false,
        ];
    }

    public function permission(): string
    {
        return McpAccess::ACCESS;
    }

    public function call(User $user, array $arguments): ToolResult
    {
        $sql = $arguments['sql'] ?? null;
        if (! is_string($sql) || trim($sql) === '') {
            return ToolResult::error('Error: sql is required.');
        }

        try {
            $result = $this->reader->run($user, $sql);
        } catch (SqlRefused | SqlFailed | SqlUnavailable $e) {
            return ToolResult::error('Error: ' . $e->getMessage());
        }

        $text = json_encode($result, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $max = (int) config('mcp.sql.max_result_chars');
        if (mb_strlen($text) > $max) {
            $text = mb_substr($text, 0, $max) . ' … [cut: result too large; select fewer columns or rows, or aggregate]';
        }

        return ToolResult::text($text, $result['row_count']);
    }
}
