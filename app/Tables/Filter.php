<?php

namespace App\Tables;

use Carbon\Carbon;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Un filtre d'une table maison (voir BaseTable).
 *
 * ⚠️ La valeur envoyée par le navigateur ne va JAMAIS telle quelle à la
 * requête : elle passe d'abord par sanitize(), qui la convertit dans le type
 * attendu (une date réelle, une option de la liste) ou la rejette. La closure
 * apply() ne reçoit donc qu'une valeur déjà validée, et la passe au query
 * builder, qui la lie en paramètre.
 */
final class Filter
{
    public const DATE = 'date';
    public const SELECT = 'select';

    private string $key;
    private string $label;
    private string $type;
    /** @var array<string|int, string> */
    private array $options = [];
    private ?Closure $apply = null;
    private bool $handledInQuery = false;

    private function __construct(string $key, string $label, string $type)
    {
        $this->key = $key;
        $this->label = $label;
        $this->type = $type;
    }

    public static function date(string $key, string $label): self
    {
        return new self($key, $label, self::DATE);
    }

    /** @param  array<string|int, string>  $options  valeur => libellé */
    public static function select(string $key, string $label, array $options): self
    {
        $filter = new self($key, $label, self::SELECT);
        $filter->options = $options;

        return $filter;
    }

    /** fn (Builder $query, $valeurValidee) => ... */
    /**
     * Le filtre est lu par query() elle-même, via BaseTable::filterValue() (déjà
     * validée). Sert à reprendre telle quelle la requête d'une table rappasoft.
     */
    public function handledInQuery(): self
    {
        $this->handledInQuery = true;

        return $this;
    }

    public function apply(Closure $apply): self
    {
        $this->apply = $apply;

        return $this;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function type(): string
    {
        return $this->type;
    }

    /** @return array<string|int, string> */
    public function options(): array
    {
        return $this->options;
    }

    /**
     * Valeur validée, ou null si la valeur brute est vide ou invalide (un filtre
     * invalide est ignoré, il ne fait pas planter la page).
     *
     * @param  mixed  $raw
     * @return mixed
     */
    public function sanitize($raw)
    {
        if (! is_string($raw) && ! is_int($raw)) {
            return null;
        }

        $raw = trim((string) $raw);

        if ($raw === '') {
            return null;
        }

        if ($this->type === self::DATE) {
            return self::strictDate($raw);
        }

        return array_key_exists($raw, $this->options) ? $raw : null;
    }

    /** Texte de la pastille « Filtres appliqués ». */
    public function display($value): string
    {
        if ($value instanceof Carbon) {
            return $value->format('d/m/Y');
        }

        return (string) ($this->options[$value] ?? $value);
    }

    public function applyTo(Builder $query, $value): void
    {
        if ($this->handledInQuery) {
            return;
        }

        if ($this->apply === null) {
            throw new LogicException("Le filtre « {$this->key} » n'a pas de closure apply().");
        }

        ($this->apply)($query, $value);
    }

    /** « 2026-12-16 » exactement, et une date qui existe (pas de 2026-02-31). */
    private static function strictDate(string $raw): ?Carbon
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            return null;
        }

        [$year, $month, $day] = array_map('intval', explode('-', $raw));

        if (! checkdate($month, $day, $year)) {
            return null;
        }

        return Carbon::createFromDate($year, $month, $day)->startOfDay();
    }
}
