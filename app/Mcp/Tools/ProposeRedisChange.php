<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\User;
use App\Services\Mcp\ProposalService;
use App\Services\Mcp\RedisKeys;
use App\Support\McpAccess;
use InvalidArgumentException;

/**
 * Proposer de retirer des scellés d'un zset de chargement / magasin, ou de
 * supprimer une clé Redis bloquante. RIEN n'est modifié par cet appel : la
 * proposition attend la confirmation de l'utilisateur dans le back-office
 * (ProposalService).
 */
class ProposeRedisChange implements Tool
{
    private ProposalService $proposals;

    public function __construct(ProposalService $proposals)
    {
        $this->proposals = $proposals;
    }

    public function name(): string
    {
        return 'propose_redis_change';
    }

    public function description(): string
    {
        return 'Propose a change to SETBC Redis keys (same families as redis_inspect): remove_members removes sealed codes '
            . 'from a chargement or magasin zset; delete_key deletes the whole key (e.g. a hash: lock that makes a purchase '
            . 'resubmission answer 429, or a stale chrg: key). Nothing is changed by this call: the current state is checked '
            . 'and the proposal is saved; the user must open confirm_url on the SETBC back office and click Confirmer within '
            . '10 minutes. Never say the change is done. Inspect the keys first, and pair Redis cleanup with the matching '
            . 'database correction (a code removed from chrg: must also leave chargement_items, or it comes back).';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'summary' => ['type' => 'string', 'description' => 'One sentence in French: what and why.'],
                'operations' => [
                    'type' => 'array',
                    'maxItems' => ProposalService::MAX_OPERATIONS,
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'family' => ['type' => 'string', 'enum' => RedisKeys::FAMILIES],
                            'id' => ['type' => 'string'],
                            'action' => ['type' => 'string', 'enum' => RedisKeys::ACTIONS],
                            'members' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Sealed codes, for remove_members.'],
                        ],
                        'required' => ['family', 'id', 'action'],
                        'additionalProperties' => false,
                    ],
                ],
                'side_effects' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Effects outside Redis, in French (database rows still to fix, terminal to resync…).'],
            ],
            'required' => ['summary', 'operations'],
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
            $proposal = $this->proposals->proposeRedis(
                $user,
                (array) ($arguments['operations'] ?? []),
                (string) ($arguments['summary'] ?? ''),
                (array) ($arguments['side_effects'] ?? [])
            );
        } catch (InvalidArgumentException $e) {
            return ToolResult::error('Error: ' . $e->getMessage());
        }

        return ToolResult::json([
            'status' => 'checked and saved; NOTHING has changed. The user must open confirm_url and click Confirmer within '
                . ProposalService::LIFETIME_MINUTES . ' minutes.',
            'proposal_id' => $proposal->id,
            'confirm_url' => ProposalService::confirmUrl($proposal->id),
            'expires_at' => $proposal->expires_at->toIso8601String(),
            'operations' => array_map(function ($r) {
                return [
                    'physical_key' => $r['before']['physical_key'],
                    'action' => $r['operation']['action'],
                    'expected' => $r['expected'],
                    'size_before' => $r['before']['size'] ?? null,
                    'members_absent' => $r['before']['members_absent'] ?? [],
                    'context' => $r['before']['context'],
                ];
            }, $proposal->rehearsal),
        ], null, $proposal->id);
    }
}
