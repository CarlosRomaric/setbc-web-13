<?php

namespace App\Services\Mcp;

use App\Models\McpProposal;
use App\Models\User;
use App\Services\Mcp\Sql\DataMap;
use App\Services\Mcp\Sql\SqlFailed;
use App\Services\Mcp\Sql\SqlMismatch;
use App\Services\Mcp\Sql\SqlUnavailable;
use App\Services\Mcp\Sql\SqlWriter;
use App\Services\Mcp\Sql\WriteGuard;
use App\Support\McpAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * ============================================================================
 *  PROPOSER, PUIS CONFIRMER (OU ANNULER) UNE CORRECTION
 * ============================================================================
 *
 * 1. PROPOSER (outil MCP, permission MCP PROPOSER) : chaque opération est
 *    validée et l'état actuel est constaté — rien n'est modifié. La proposition
 *    est enregistrée pour 10 minutes ; Claude reçoit le lien de confirmation.
 * 2. CONFIRMER (back-office, permission MCP CONFIRMER, ET seulement par celui
 *    qui a proposé — choix du propriétaire, 04/11/2026) :
 *      - la proposition est « prise » par un UPDATE … WHERE status = 'pending' :
 *        deux clics, deux onglets, un seul passe ;
 *      - l'état est relu ; s'il a changé depuis la proposition → « mismatch »,
 *        rien n'est exécuté ;
 *      - sinon tout est exécuté ensemble, et le résultat est comparé à
 *        l'attendu.
 * 3. Proposition, confirmation et annulation laissent leur ligne dans mcp_logs.
 *
 * SQL (kind = sql) : la répétition est une transaction annulée (SqlWriter) ;
 * à la confirmation, les instructions sont rejouées dans UNE transaction, et
 * tout est annulé si un nombre de lignes diffère (statut mismatch, rien changé).
 *
 * Redis n'a pas de retour arrière : si le résultat diffère de l'attendu (une
 * écriture concurrente entre la relecture et l'exécution, fenêtre de quelques
 * millisecondes), c'est SIGNALÉ (statut mismatch, détail dans result), pas annulé.
 */
class ProposalService
{
    public const LIFETIME_MINUTES = 10;
    public const MAX_OPERATIONS = 10;
    public const MAX_TEXT = 300;
    public const MAX_SIDE_EFFECTS = 5;

    private RedisKeys $redis;
    private SqlWriter $sql;
    private McpLogger $logger;

    public function __construct(RedisKeys $redis, SqlWriter $sql, McpLogger $logger)
    {
        $this->redis = $redis;
        $this->sql = $sql;
        $this->logger = $logger;
    }

    public static function confirmUrl(string $id): string
    {
        return config('mcp.base_url') . '/mcp/propositions/' . $id;
    }

    /** @throws InvalidArgumentException si la proposition est refusée (message pour Claude) */
    public function proposeRedis(User $user, array $operations, string $summary, array $sideEffects = []): McpProposal
    {
        [$summary, $sideEffects] = $this->texts($summary, $sideEffects);
        if ($operations === [] || count($operations) > self::MAX_OPERATIONS) {
            throw new InvalidArgumentException('Give 1 to ' . self::MAX_OPERATIONS . ' operations.');
        }

        $rehearsals = [];
        $seen = [];
        foreach (array_values($operations) as $i => $operation) {
            if (! is_array($operation)) {
                throw new InvalidArgumentException("Operation {$i} must be an object.");
            }
            try {
                $rehearsed = $this->redis->rehearse($operation);
            } catch (InvalidArgumentException $e) {
                throw new InvalidArgumentException("Operation {$i}: " . $e->getMessage());
            }

            // Deux opérations sur la même clé : l'état constaté de la seconde
            // serait faux une fois la première exécutée.
            $key = $rehearsed['before']['key'];
            if (isset($seen[$key])) {
                throw new InvalidArgumentException("Operation {$i}: {$rehearsed['before']['physical_key']} is already targeted by operation {$seen[$key]}; merge them.");
            }
            $seen[$key] = $i;
            $rehearsals[] = $rehearsed;
        }

        return McpProposal::create([
            'id' => Str::random(22),
            'user_id' => (string) $user->getKey(),
            'kind' => 'redis',
            'summary' => $summary,
            'side_effects' => $sideEffects,
            'operations' => array_column($rehearsals, 'operation'),
            'rehearsal' => $rehearsals,
            'status' => McpProposal::PENDING,
            'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
        ]);
    }

    /**
     * Proposer des INSERT / UPDATE / DELETE : contrôlés (WriteGuard), répétés
     * dans une transaction annulée (SqlWriter), enregistrés avec les lignes
     * avant / après — masquées pour qui n'a pas MCP DONNEES PERSONNELLES.
     *
     * @throws InvalidArgumentException (SqlRefused) | SqlUnavailable | SqlFailed
     */
    public function proposeSql(User $user, array $statements, string $summary, array $sideEffects = []): McpProposal
    {
        [$summary, $sideEffects] = $this->texts($summary, $sideEffects);
        $personal = McpAccess::allows($user, McpAccess::PERSONAL_DATA);
        $rehearsal = $this->sql->rehearse(WriteGuard::checkAll(array_map('strval', $statements), $personal));

        return McpProposal::create([
            'id' => Str::random(22),
            'user_id' => (string) $user->getKey(),
            'kind' => 'sql',
            'summary' => $summary,
            'side_effects' => $sideEffects,
            'operations' => array_column($rehearsal, 'sql'),
            'rehearsal' => $personal ? $rehearsal : self::masked($rehearsal),
            'status' => McpProposal::PENDING,
            'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
        ]);
    }

    /** Qui peut la consulter : son auteur, ou un porteur de MCP JOURNAL. */
    public static function canView(?User $user, McpProposal $proposal): bool
    {
        return $user !== null
            && (strtolower((string) $user->getKey()) === strtolower((string) $proposal->user_id) || McpAccess::canReadJournal($user));
    }

    /** Qui peut décider de cette proposition : son auteur, porteur de MCP CONFIRMER. */
    public static function canDecide(?User $user, McpProposal $proposal): bool
    {
        return $user !== null
            && strtolower((string) $user->getKey()) === strtolower((string) $proposal->user_id)
            && McpAccess::allows($user, McpAccess::CONFIRM);
    }

    public function confirm(User $user, McpProposal $proposal, Request $request): McpProposal
    {
        $this->authorize($user, $proposal);
        $this->take($proposal, 'running');

        [$status, $result] = $proposal->kind === 'sql'
            ? $this->applySql($user, $proposal)
            : $this->applyRedis($proposal);

        $proposal->forceFill(['status' => $status, 'decided_at' => now(), 'result' => $result])->save();
        $this->log($request, $user, $proposal, 'proposal.confirm', $status !== McpProposal::CONFIRMED);

        return $proposal;
    }

    /** @return array{0: string, 1: array} statut, résultat */
    private function applySql(User $user, McpProposal $proposal): array
    {
        try {
            $done = $this->sql->execute($proposal->rehearsal);
        } catch (SqlMismatch $e) {
            return [McpProposal::MISMATCH, ['error' => $e->getMessage()]];
        } catch (SqlFailed | SqlUnavailable $e) {
            return [McpProposal::FAILED, ['error' => $e->getMessage()]];
        } catch (Throwable $e) {
            report($e);

            return [McpProposal::FAILED, ['error' => 'The execution failed: ' . $e->getMessage()]];
        }

        if (! McpAccess::allows($user, McpAccess::PERSONAL_DATA)) {
            $done = self::masked($done);
        }

        return [McpProposal::CONFIRMED, ['statements' => array_map(function ($r) {
            return array_intersect_key($r, array_flip(['kind', 'table', 'rows', 'columns', 'before', 'after']));
        }, $done)]];
    }

    /** @return array{0: string, 1: array} statut, résultat */
    private function applyRedis(McpProposal $proposal): array
    {
        $result = ['operations' => []];
        $status = McpProposal::CONFIRMED;

        try {
            foreach ($proposal->rehearsal as $i => $rehearsed) {
                $drift = $this->redis->drift($rehearsed);
                if ($drift !== null) {
                    $status = McpProposal::MISMATCH;
                    $result['error'] = "Nothing was changed. Operation {$i}: {$drift}";
                    break;
                }
            }

            if ($status === McpProposal::CONFIRMED) {
                $counts = $this->redis->apply($proposal->rehearsal);
                foreach ($proposal->rehearsal as $i => $rehearsed) {
                    $expected = (int) array_values($rehearsed['expected'])[0];
                    $done = $counts[$i] ?? null;
                    $result['operations'][] = [
                        'physical_key' => $rehearsed['before']['physical_key'],
                        'action' => $rehearsed['operation']['action'],
                        'expected' => $expected,
                        'done' => $done,
                    ];
                    if ($done !== $expected) {
                        $status = McpProposal::MISMATCH;
                        $result['error'] = 'Executed, but the result differs from the proposal: see operations.';
                    }
                }
            }
        } catch (Throwable $e) {
            report($e);
            $status = McpProposal::FAILED;
            $result['error'] = 'The execution failed: ' . $e->getMessage();
        }

        return [$status, $result];
    }

    public function cancel(User $user, McpProposal $proposal, Request $request): McpProposal
    {
        $this->authorize($user, $proposal);
        $this->take($proposal, McpProposal::CANCELLED);

        $proposal->forceFill(['decided_at' => now()])->save();
        $this->log($request, $user, $proposal, 'proposal.cancel', false);

        return $proposal;
    }

    /** @return array{0: string, 1: string[]} */
    private function texts(string $summary, array $sideEffects): array
    {
        $summary = trim($summary);
        if ($summary === '' || mb_strlen($summary) > self::MAX_TEXT) {
            throw new InvalidArgumentException('summary is required (one sentence in French, at most ' . self::MAX_TEXT . ' characters).');
        }
        if (count($sideEffects) > self::MAX_SIDE_EFFECTS) {
            throw new InvalidArgumentException('At most ' . self::MAX_SIDE_EFFECTS . ' side_effects.');
        }

        return [$summary, array_values(array_filter(array_map(function ($s) {
            return mb_substr(trim((string) $s), 0, self::MAX_TEXT);
        }, $sideEffects), 'strlen'))];
    }

    private static function masked(array $statements): array
    {
        return array_map(function ($r) {
            $r['before'] = DataMap::maskRows($r['table'], $r['columns'], $r['before']);
            $r['after'] = DataMap::maskRows($r['table'], $r['columns'], $r['after']);

            return $r;
        }, $statements);
    }

    private function authorize(User $user, McpProposal $proposal): void
    {
        if (! self::canDecide($user, $proposal)) {
            throw new RuntimeException('Seul l\'auteur de la proposition, avec la permission ' . McpAccess::CONFIRM . ', peut en décider.');
        }
    }

    /** Passe pending → $status d'un seul coup ; échoue si quelqu'un est passé avant, ou si c'est expiré. */
    private function take(McpProposal $proposal, string $status): void
    {
        $taken = McpProposal::whereKey($proposal->getKey())
            ->where('status', McpProposal::PENDING)
            ->where('expires_at', '>', now())
            ->update(['status' => $status, 'updated_at' => now()]);

        if ($taken !== 1) {
            throw new RuntimeException('Cette proposition n\'est plus en attente (déjà traitée, ou expirée après ' . self::LIFETIME_MINUTES . ' minutes).');
        }

        $proposal->status = $status;
    }

    private function log(Request $request, User $user, McpProposal $proposal, string $event, bool $isError): void
    {
        $this->logger->record($request, $event, [
            'user_id' => (string) $user->getKey(),
            'proposal_id' => $proposal->id,
            'request' => $this->logger->encode(['operations' => $proposal->operations, 'summary' => $proposal->summary]),
            'response' => $this->logger->encode(['status' => $proposal->status, 'result' => $proposal->result]),
            'http_status' => 200,
            'is_error' => $isError,
        ]);
    }
}
