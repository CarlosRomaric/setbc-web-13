<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\User;
use App\Services\Mcp\ProposalService;
use App\Services\Mcp\Sql\DataMap;
use App\Services\Mcp\Sql\SqlFailed;
use App\Services\Mcp\Sql\SqlUnavailable;
use App\Services\Mcp\Sql\WriteGuard;
use App\Support\McpAccess;
use InvalidArgumentException;

/**
 * Proposer une correction des données (INSERT / UPDATE / DELETE). RIEN n'est
 * modifié par cet appel : les instructions sont répétées dans une transaction
 * annulée, puis l'utilisateur relit les lignes et confirme dans le back-office
 * (ProposalService). Il n'existe volontairement aucun outil pour confirmer.
 */
class ProposeWrite implements Tool
{
    private const SAMPLE_ROWS = 5;

    private ProposalService $proposals;

    public function __construct(ProposalService $proposals)
    {
        $this->proposals = $proposals;
    }

    public function name(): string
    {
        return 'propose_write';
    }

    public function description(): string
    {
        return 'Propose a change to the SETBC data. The statements (INSERT, UPDATE or DELETE, one per item, each UPDATE '
            . 'and DELETE with a WHERE) are rehearsed in a transaction that is rolled back; NOTHING is changed by this call. '
            . 'The user must open confirm_url on the SETBC back office, review the rows that would change and click '
            . 'Confirmer within ' . ProposalService::LIFETIME_MINUTES . ' minutes; the statements are then replayed and '
            . 'everything is undone if a row count differs. Never say the change is done. Tables that can be changed: '
            . implode(', ', DataMap::WRITABLE_TABLES) . '. At most ' . WriteGuard::MAX_STATEMENTS . ' statements, '
            . config('mcp.sql.max_rows_per_statement') . ' rows each. No CTE, OUTPUT, TOP or table hints. Read the current '
            . 'rows with run_select first, and list what SQL cannot do (Redis keys, SYDORE, terminal resync) in side_effects.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'statements' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'maxItems' => WriteGuard::MAX_STATEMENTS,
                    'description' => 'Statements in execution order, one per item.',
                ],
                'summary' => ['type' => 'string', 'description' => 'One sentence, in French, saying what the change does and why.'],
                'side_effects' => [
                    'type' => 'array',
                    'items' => ['type' => 'string'],
                    'description' => 'Effects SQL cannot do (Redis keys, files, SYDORE), in French.',
                ],
            ],
            'required' => ['statements', 'summary'],
            'additionalProperties' => false,
        ];
    }

    public function permission(): string
    {
        return McpAccess::PROPOSE;
    }

    public function call(User $user, array $arguments): ToolResult
    {
        try {
            $proposal = $this->proposals->proposeSql(
                $user,
                (array) ($arguments['statements'] ?? []),
                (string) ($arguments['summary'] ?? ''),
                (array) ($arguments['side_effects'] ?? [])
            );
        } catch (InvalidArgumentException | SqlFailed | SqlUnavailable $e) {
            return ToolResult::error('Error: ' . $e->getMessage());
        }

        $rows = array_sum(array_column($proposal->rehearsal, 'rows'));

        return ToolResult::json([
            'status' => 'rehearsed and rolled back; NOTHING has changed. The user must open confirm_url and click Confirmer within '
                . ProposalService::LIFETIME_MINUTES . ' minutes.',
            'proposal_id' => $proposal->id,
            'confirm_url' => ProposalService::confirmUrl($proposal->id),
            'expires_at' => $proposal->expires_at->toIso8601String(),
            'total_rows' => $rows,
            'statements' => array_map(function ($r) {
                return [
                    'kind' => $r['kind'],
                    'table' => $r['table'],
                    'rows' => $r['rows'],
                    'columns' => $r['columns'],
                    'before_sample' => array_slice($r['before'], 0, self::SAMPLE_ROWS),
                    'after_sample' => array_slice($r['after'], 0, self::SAMPLE_ROWS),
                ];
            }, $proposal->rehearsal),
        ], $rows, $proposal->id);
    }
}
