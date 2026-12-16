<?php

namespace App\Tables;

use Closure;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Une colonne d'une table maison (voir BaseTable).
 *
 * ⚠️ La clé (« name », « speculation_id »…) est la SEULE chose que le navigateur
 * connaît de la colonne : c'est elle qu'il renvoie pour demander un tri. La
 * colonne SQL réellement triée est gardée côté serveur et n'est jamais lue dans
 * la requête du navigateur. C'est ce qui rend le tri imperméable à l'injection :
 * un nom de colonne ne peut pas passer en paramètre lié, il doit donc venir
 * d'une liste écrite dans le code.
 */
final class Column
{
    /** Nom de colonne SQL simple ou « table.colonne », rien d'autre. */
    private const SQL_IDENTIFIER = '/^[A-Za-z_][A-Za-z0-9_]*(\.[A-Za-z_][A-Za-z0-9_]*)?$/';

    private string $label;
    private string $key;
    private ?string $sortColumn = null;
    private ?Closure $sortUsing = null;
    private ?Closure $formatter = null;

    private function __construct(string $label, string $key)
    {
        if (! preg_match(self::SQL_IDENTIFIER, $key)) {
            throw new InvalidArgumentException("Clé de colonne invalide : {$key}");
        }

        $this->label = $label;
        $this->key = $key;
    }

    public static function make(string $label, string $key): self
    {
        return new self($label, $key);
    }

    /**
     * Rend la colonne triable. Par défaut sur sa clé ; on peut viser une autre
     * colonne SQL (« agribusinesses.name ») ou passer une closure pour un tri
     * complexe : fn (Builder $query, string $direction) => ...
     *
     * @param  string|Closure|null  $using
     */
    public function sortable($using = null): self
    {
        if ($using instanceof Closure) {
            $this->sortUsing = $using;

            return $this;
        }

        $column = $using ?? $this->key;

        if (! preg_match(self::SQL_IDENTIFIER, $column)) {
            throw new InvalidArgumentException("Colonne de tri invalide : {$column}");
        }

        $this->sortColumn = $column;

        return $this;
    }

    /**
     * Mise en forme de la cellule : fn ($valeur, $ligne) => string|View|Htmlable|null.
     *
     * Une chaîne est TOUJOURS échappée à l'affichage. Pour du HTML, rendre une vue
     * Blade (qui échappe ses propres variables) : il n'existe volontairement pas
     * d'équivalent du « asHtml() » de rappasoft.
     */
    public function format(Closure $formatter): self
    {
        $this->formatter = $formatter;

        return $this;
    }

    public function label(): string
    {
        return $this->label;
    }

    public function key(): string
    {
        return $this->key;
    }

    public function isSortable(): bool
    {
        return $this->sortColumn !== null || $this->sortUsing !== null;
    }

    /** @param  string  $direction  déjà réduit à « asc » ou « desc » par BaseTable */
    public function applySort(Builder $query, string $direction): void
    {
        if ($this->sortUsing !== null) {
            ($this->sortUsing)($query, $direction);

            return;
        }

        $query->orderBy($this->sortColumn, $direction);
    }

    /** @return mixed */
    public function value($row)
    {
        $value = data_get($row, $this->key);

        return $this->formatter ? ($this->formatter)($value, $row) : $value;
    }
}
