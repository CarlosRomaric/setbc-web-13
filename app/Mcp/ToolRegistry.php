<?php

namespace App\Mcp;

use App\Mcp\Tools\ProposeRedisChange;
use App\Mcp\Tools\ProposeWrite;
use App\Mcp\Tools\RedisInspect;
use App\Mcp\Tools\RunSelect;
use App\Mcp\Tools\SetbcGuide;
use App\Models\User;
use App\Support\McpAccess;

/**
 * ============================================================================
 *  LES OUTILS DU SERVEUR MCP, FILTRÉS PAR PERMISSION
 * ============================================================================
 *
 * Un utilisateur ne voit (tools/list) et ne peut appeler (tools/call) QUE les
 * outils dont il porte la permission. Un outil absent de sa liste répond
 * « outil inconnu », exactement comme un nom inventé : on ne confirme pas
 * l'existence d'un outil à quelqu'un qui n'y a pas droit.
 */
class ToolRegistry
{
    /** @var array<int, class-string<Tool>> */
    private const TOOLS = [
        SetbcGuide::class,
        RunSelect::class,
        ProposeWrite::class,
        RedisInspect::class,
        ProposeRedisChange::class,
    ];

    /** @return array<string, Tool> */
    public function all(): array
    {
        $tools = [];
        foreach (self::TOOLS as $class) {
            $tool = app($class);
            $tools[$tool->name()] = $tool;
        }

        return $tools;
    }

    /** @return array<string, Tool> */
    public function availableTo(User $user): array
    {
        return array_filter($this->all(), function (Tool $tool) use ($user) {
            return McpAccess::allows($user, $tool->permission());
        });
    }

    public function find(User $user, string $name): ?Tool
    {
        return $this->availableTo($user)[$name] ?? null;
    }
}
