<?php

namespace App\Mcp\Tools;

use App\Mcp\Tool;
use App\Mcp\ToolResult;
use App\Models\User;
use App\Support\McpAccess;

/**
 * Le guide métier de SETBC : tables, liens, pièges de données et ordre des
 * corrections. Claude l'appelle une fois avant d'interroger la base.
 *
 * Le texte vit dans resources/mcp/guide.md — copie du playbook de l'assistant
 * du Mac mini. Le corriger là, pas ici.
 */
class SetbcGuide implements Tool
{
    public function name(): string
    {
        return 'setbc_guide';
    }

    public function description(): string
    {
        return 'The SETBC data guide: tables, joins, data traps and correction procedures. '
            . 'Call it once before querying.';
    }

    public function inputSchema(): array
    {
        return ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false];
    }

    public function permission(): string
    {
        return McpAccess::ACCESS;
    }

    public function call(User $user, array $arguments): ToolResult
    {
        return ToolResult::text(trim(file_get_contents(resource_path('mcp/guide.md'))));
    }
}
