<?php

namespace App\Services\Mcp;

use App\Models\Chargement;
use App\Models\Purchase;
use App\Models\User;
use Illuminate\Support\Facades\Redis;
use InvalidArgumentException;

/**
 * ============================================================================
 *  LES CLÉS REDIS QUE CLAUDE PEUT LIRE ET (FAIRE) SUPPRIMER
 * ============================================================================
 *
 * Claude ne donne JAMAIS une clé brute. Il donne une FAMILLE et un IDENTIFIANT ;
 * c'est ce fichier qui fabrique la clé. Cinq familles, toutes liées aux
 * chargements et aux achats bloqués :
 *
 *   chargement        chrg:<référence du chargement>   zset des scellés chargés,
 *                     relu par le TPE du magasinier AVANT la base. Un scellé
 *                     resté ici revient à la re-soumission (RetraitScelles).
 *   magasin           mag:<user_id du magasinier>      zset des scellés scannés
 *                     au magasin avant le chargement (StoreChargementJob).
 *   chargement_items  items_<5 premiers codes>          verrou de re-soumission
 *                     d'un chargement (StoreChargementJob).
 *   purchase_hash     hash:<crc32 sur 8 caractères>    verrou anti-doublon d'un
 *                     achat, SANS expiration : resté posé, la ressaisie répond 429
 *                     (PreventSameRequestSync).
 *   purchase          achats:<id de l'achat>           verrou d'un achat.
 *
 * Deux actions : retirer des scellés d'un zset (remove_members) ou supprimer la
 * clé entière (delete_key).
 *
 * ----------------------------------------------------------------------------
 *  ⚠️ LE PRÉFIXE LARAVEL
 * ----------------------------------------------------------------------------
 *
 * config('database.redis.options.prefix') — par défaut « <app>_database_ » —
 * est ajouté par la façade Redis à CHAQUE clé. « chrg:R1 » est donc stocké sous
 * « <préfixe>chrg:R1 ». Conséquences, toutes appliquées ici :
 *   - toutes les commandes passent par la façade avec la clé LOGIQUE (sans
 *     préfixe) : la façade ajoute le préfixe une fois, et une seule ;
 *   - JAMAIS de KEYS ni de SCAN pour trouver une clé : ils rendent des clés
 *     DÉJÀ préfixées, qu'une commande suivante préfixerait une seconde fois —
 *     elle viserait alors une clé qui n'existe pas, sans erreur ;
 *   - l'écran et le journal montrent AUSSI la clé physique (préfixe compris),
 *     pour qu'un humain la retrouve telle quelle dans redis-cli.
 */
class RedisKeys
{
    public const FAMILIES = ['chargement', 'magasin', 'chargement_items', 'purchase_hash', 'purchase'];
    public const ACTIONS = ['remove_members', 'delete_key'];

    /** Familles dont la clé est un zset de codes de scellés. */
    private const ZSET_FAMILIES = ['chargement', 'magasin'];

    private const PATTERNS = [
        'chargement' => '/^[A-Za-z0-9_\-\/\.]{1,64}$/',
        'magasin' => '/^[0-9a-fA-F\-]{36}$/',
        'chargement_items' => '/^[A-Za-z0-9\-]{4,200}$/',
        'purchase_hash' => '/^[0-9a-f]{8}$/',
        'purchase' => '/^[0-9a-fA-F\-]{36}$/',
    ];

    /** Même forme qu'un code de scellé dans RetraitScelles::normaliser(). */
    private const MEMBER_PATTERN = '/^[A-Za-z0-9\-]{4,30}$/';

    public const MAX_MEMBERS = 2000;
    private const PREVIEW_MEMBERS = 50;

    public static function prefix(): string
    {
        return (string) config('database.redis.options.prefix', '');
    }

    /** La clé telle que la façade la reçoit — SANS le préfixe. */
    public function logicalKey(string $family, string $id): string
    {
        if (! in_array($family, self::FAMILIES, true)) {
            throw new InvalidArgumentException('Unknown key family: ' . $family . '. Allowed: ' . implode(', ', self::FAMILIES) . '.');
        }

        $id = trim($id);
        if (! preg_match(self::PATTERNS[$family], $id)) {
            throw new InvalidArgumentException("Invalid identifier for {$family}: " . mb_substr($id, 0, 80));
        }

        switch ($family) {
            case 'chargement':
                return 'chrg:' . $id;
            case 'magasin':
                return 'mag:' . $id;
            case 'chargement_items':
                return 'items_' . $id;
            case 'purchase_hash':
                return 'hash:' . $id;
            default:
                return 'achats:' . strtolower($id);
        }
    }

    /** La clé telle qu'elle existe dans Redis — préfixe compris. */
    public function physicalKey(string $logicalKey): string
    {
        return self::prefix() . $logicalKey;
    }

    /**
     * L'état d'une clé, sans rien modifier. Pour un zset, on dit aussi lesquels
     * des codes demandés y sont.
     */
    public function inspect(string $family, string $id, array $members = []): array
    {
        $key = $this->logicalKey($family, $id);
        $members = $this->members($members, false);
        $type = $this->type($key);

        $state = [
            'family' => $family,
            'id' => trim($id),
            'key' => $key,
            'physical_key' => $this->physicalKey($key),
            'exists' => $type !== 'none',
            'type' => $type,
            'ttl_seconds' => $type === 'none' ? null : (int) Redis::ttl($key),
            'context' => $this->context($family, trim($id)),
        ];

        if ($type === 'zset') {
            $state['size'] = (int) Redis::zcard($key);
            $state['preview'] = array_map('strval', Redis::zrange($key, 0, self::PREVIEW_MEMBERS - 1));
        } elseif ($type === 'string') {
            $value = (string) Redis::get($key);
            $state['size'] = strlen($value);
            $state['preview'] = mb_substr($value, 0, 500);
        } elseif ($type !== 'none') {
            $state['size'] = null;
        }

        if ($members !== []) {
            [$present, $absent] = $this->split($key, $type, $members);
            $state['members_present'] = $present;
            $state['members_absent'] = $absent;
        }

        return $state;
    }

    /**
     * Valide une opération et constate l'état actuel (rien n'est modifié). Lève
     * InvalidArgumentException avec un message pour Claude si elle est refusée.
     */
    public function rehearse(array $operation): array
    {
        $family = (string) ($operation['family'] ?? '');
        $action = (string) ($operation['action'] ?? '');
        $id = (string) ($operation['id'] ?? '');

        if (! in_array($action, self::ACTIONS, true)) {
            throw new InvalidArgumentException('Unknown action: ' . $action . '. Allowed: ' . implode(', ', self::ACTIONS) . '.');
        }

        $members = $action === 'remove_members' ? $this->members((array) ($operation['members'] ?? []), true) : [];
        if ($action === 'remove_members' && ! in_array($family, self::ZSET_FAMILIES, true)) {
            throw new InvalidArgumentException("remove_members only applies to the zset families (chargement, magasin), not {$family}.");
        }

        $state = $this->inspect($family, $id, $members);

        if (! $state['exists']) {
            throw new InvalidArgumentException("The key {$state['physical_key']} does not exist: nothing to change.");
        }

        if (in_array($family, self::ZSET_FAMILIES, true) && $state['type'] !== 'zset') {
            throw new InvalidArgumentException("The key {$state['physical_key']} is a {$state['type']}, not a zset: refused.");
        }

        if ($action === 'remove_members' && $state['members_present'] === []) {
            throw new InvalidArgumentException("None of the given codes is in {$state['physical_key']}: nothing to remove.");
        }

        return [
            'operation' => ['family' => $family, 'id' => $state['id'], 'action' => $action, 'members' => $members],
            'before' => $state,
            'expected' => $action === 'remove_members'
                ? ['removed' => count($state['members_present'])]
                : ['deleted_keys' => 1],
        ];
    }

    /**
     * Relit l'état et dit s'il est resté celui de la répétition. Rend null si
     * oui, sinon la raison du refus.
     */
    public function drift(array $rehearsed): ?string
    {
        $op = $rehearsed['operation'];
        $before = $rehearsed['before'];
        $now = $this->inspect($op['family'], $op['id'], $op['members']);

        if (! $now['exists'] || $now['type'] !== $before['type']) {
            return "{$now['physical_key']}: the key no longer exists or changed type.";
        }

        if ($op['action'] === 'remove_members' && $now['members_present'] !== $before['members_present']) {
            return "{$now['physical_key']}: the codes present have changed since the proposal.";
        }

        if ($op['action'] === 'delete_key' && ($now['size'] ?? null) !== ($before['size'] ?? null)) {
            return "{$now['physical_key']}: the key size changed since the proposal ({$before['size']} → {$now['size']}).";
        }

        return null;
    }

    /**
     * Exécute des opérations déjà répétées, toutes ensemble (MULTI/EXEC).
     *
     * @return array<int, int> pour chaque opération, le nombre d'éléments retirés ou de clés supprimées
     */
    public function apply(array $rehearsals): array
    {
        $results = Redis::transaction(function ($redis) use ($rehearsals) {
            foreach ($rehearsals as $rehearsed) {
                $op = $rehearsed['operation'];
                $key = $this->logicalKey($op['family'], $op['id']);

                if ($op['action'] === 'remove_members') {
                    $redis->zrem($key, ...$rehearsed['before']['members_present']);
                } else {
                    $redis->del($key);
                }
            }
        });

        return array_map('intval', array_values((array) $results));
    }

    private function members(array $members, bool $required): array
    {
        $clean = [];
        foreach ($members as $member) {
            if (! is_scalar($member)) {
                throw new InvalidArgumentException('members must be a list of sealed codes.');
            }
            $code = preg_replace('/\s+/u', '', (string) $member);
            if (! preg_match(self::MEMBER_PATTERN, $code)) {
                throw new InvalidArgumentException('Invalid sealed code: ' . mb_substr($code, 0, 40));
            }
            $clean[$code] = true;
        }

        if ($required && $clean === []) {
            throw new InvalidArgumentException('remove_members needs at least one sealed code in members.');
        }
        if (count($clean) > self::MAX_MEMBERS) {
            throw new InvalidArgumentException('At most ' . self::MAX_MEMBERS . ' codes per operation.');
        }

        return array_map('strval', array_keys($clean));
    }

    /** @return array{0: string[], 1: string[]} */
    private function split(string $key, string $type, array $members): array
    {
        if ($type !== 'zset') {
            return [[], $members];
        }

        $present = [];
        $absent = [];
        foreach ($members as $member) {
            $score = Redis::zscore($key, $member);
            if ($score !== false && $score !== null) {
                $present[] = $member;
            } else {
                $absent[] = $member;
            }
        }

        return [$present, $absent];
    }

    /** phpredis rend un entier, predis une chaîne : on ramène tout au nom. */
    private function type(string $key): string
    {
        $type = Redis::type($key);
        if (is_object($type) && method_exists($type, 'getPayload')) {
            $type = $type->getPayload();
        }

        $names = [0 => 'none', 1 => 'string', 2 => 'set', 3 => 'list', 4 => 'zset', 5 => 'hash', 6 => 'stream'];

        return is_int($type) ? ($names[$type] ?? 'unknown') : strtolower((string) $type);
    }

    /** Ce que la base dit de l'identifiant — pour que l'humain sache ce qu'il touche. */
    private function context(string $family, string $id): ?array
    {
        switch ($family) {
            case 'chargement':
                $chargement = Chargement::where('reference', $id)->first(['id', 'reference', 'status', 'date']);

                return $chargement
                    ? ['chargement_id' => (string) $chargement->id, 'status' => $chargement->status, 'date' => (string) $chargement->date]
                    : ['warning' => 'no chargement with this reference in the database'];
            case 'magasin':
                $user = User::find($id, ['id', 'username']);

                return $user ? ['username' => $user->username] : ['warning' => 'no user with this id in the database'];
            case 'purchase':
                $purchase = Purchase::find($id, ['id', 'reference', 'status']);

                return $purchase
                    ? ['reference' => $purchase->reference, 'status' => $purchase->status]
                    : ['warning' => 'no purchase with this id in the database'];
            default:
                return null;
        }
    }
}
