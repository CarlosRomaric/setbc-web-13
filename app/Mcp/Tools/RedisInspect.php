<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\User;
use App\Services\Mcp\RedisKeys;
use App\Support\McpAccess;
use InvalidArgumentException;

/**
 * Lire l'état d'une clé Redis des chargements ou des achats, sans rien
 * modifier : existe-t-elle, combien d'éléments, tels scellés y sont-ils ?
 * Claude s'en sert avant de proposer une suppression (propose_redis_change).
 *
 * Seulement les cinq familles de RedisKeys, jamais une clé libre.
 */
class RedisInspect implements Tool
{
    private RedisKeys $keys;

    public function __construct(RedisKeys $keys)
    {
        $this->keys = $keys;
    }

    public function name(): string
    {
        return 'redis_inspect';
    }

    public function description(): string
    {
        return 'Read the state of one SETBC Redis key, without changing anything. Families: '
            . 'chargement (chrg:<chargement reference>, zset of sealed codes loaded, read by the warehouse terminal before the database), '
            . 'magasin (mag:<warehouse user id>, zset of codes scanned before the chargement), '
            . 'chargement_items (items_<first 5 codes concatenated>, resubmission lock), '
            . 'purchase_hash (hash:<8-char crc32>, anti-duplicate lock without expiry: a purchase resubmitted gets 429 while it exists), '
            . 'purchase (achats:<purchase id>). Give members (sealed codes) to learn which are in a zset. '
            . 'physical_key is the key as stored, with the Laravel prefix.';
    }

    public function inputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'family' => ['type' => 'string', 'enum' => RedisKeys::FAMILIES],
                'id' => ['type' => 'string', 'description' => 'Chargement reference, user id, codes, hash or purchase id — without any prefix.'],
                'members' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Optional sealed codes to look for.'],
            ],
            'required' => ['family', 'id'],
            'additionalProperties' => false,
        ];
    }

    public function permission(): string
    {
        return McpAccess::ACCESS;
    }

    public function call(User $user, array $arguments): ToolResult
    {
        try {
            $state = $this->keys->inspect(
                (string) ($arguments['family'] ?? ''),
                (string) ($arguments['id'] ?? ''),
                (array) ($arguments['members'] ?? [])
            );
        } catch (InvalidArgumentException $e) {
            return ToolResult::error('Error: ' . $e->getMessage());
        }

        return ToolResult::json($state, $state['size'] ?? null);
    }
}
