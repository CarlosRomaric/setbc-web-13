<?php

namespace App\Mcp;

use App\Models\User;

/**
 * Un outil que Claude peut appeler par le serveur MCP.
 *
 * L'utilisateur est TOUJOURS celui du jeton OAuth, jamais une valeur venue des
 * arguments : un outil n'a aucun moyen d'agir au nom de quelqu'un d'autre.
 */
interface Tool
{
    /** Nom technique, tel que Claude l'appelle (run_select…). */
    public function name(): string;

    /** Ce que fait l'outil — lu par Claude pour décider quand l'appeler. */
    public function description(): string;

    /** JSON Schema des arguments. */
    public function inputSchema(): array;

    /** La permission sans laquelle l'outil n'est ni listé ni appelable. */
    public function permission(): string;

    /**
     * Exécute l'outil. Une erreur que Claude peut corriger (requête refusée,
     * argument manquant) se rend comme ToolResult::error(), pas en exception.
     */
    public function call(User $user, array $arguments): ToolResult;
}
