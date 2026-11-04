<?php

namespace App\Mcp;

/**
 * Le résultat d'un outil : un texte pour Claude, et ce que le journal doit en
 * retenir (nombre de lignes, proposition créée).
 */
final class ToolResult
{
    public string $text;
    public bool $isError;
    public ?int $rows;
    public ?string $proposalId;

    private function __construct(string $text, bool $isError, ?int $rows = null, ?string $proposalId = null)
    {
        $this->text = $text;
        $this->isError = $isError;
        $this->rows = $rows;
        $this->proposalId = $proposalId;
    }

    public static function text(string $text, ?int $rows = null, ?string $proposalId = null): self
    {
        return new self($text, false, $rows, $proposalId);
    }

    public static function json(array $payload, ?int $rows = null, ?string $proposalId = null): self
    {
        return new self(
            json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR),
            false,
            $rows,
            $proposalId
        );
    }

    public static function error(string $message): self
    {
        return new self($message, true);
    }

    /** La forme attendue par le protocole MCP pour un résultat de tools/call. */
    public function toMcp(): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $this->text]],
            'isError' => $this->isError,
        ];
    }
}
