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

    /** Classes CSS d'en-tête : lettres, chiffres, espaces, « - », « _ », « : », « / ». */
    private const CSS_CLASSES = '/^[A-Za-z0-9 _:\/\-]*$/';

    private string $label;
    private ?string $key;
    private ?string $sortColumn = null;
    private ?Closure $sortUsing = null;
    private ?Closure $formatter = null;
    private bool $searchable = false;
    private ?Closure $searchUsing = null;
    private string $class = '';

    private function __construct(string $label, ?string $key)
    {
        if ($key !== null && ! preg_match(self::SQL_IDENTIFIER, $key)) {
            throw new InvalidArgumentException("Clé de colonne invalide : {$key}");
        }

        $this->label = $label;
        $this->key = $key;
    }

    /**
     * Sans clé, la colonne n'affiche que ce que rend format() (actions, statut
     * calculé…) et ne peut être ni triée ni cherchée par défaut.
     */
    public static function make(string $label, ?string $key = null): self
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

        if ($column === null || ! preg_match(self::SQL_IDENTIFIER, $column)) {
            throw new InvalidArgumentException("Colonne de tri invalide : {$column}");
        }

        $this->sortColumn = $column;

        return $this;
    }

    /**
     * Colonne prise dans la recherche globale. Par défaut « clé LIKE %terme% »
     * (terme échappé) ; ou une closure fn (Builder $query, string $like), où
     * $like est déjà échappé et entouré de %. Les colonnes cherchées sont
     * réunies par des OR, dans un groupe : la recherche n'annule jamais les
     * filtres ni le périmètre de query().
     */
    public function searchable(?Closure $using = null): self
    {
        if ($using === null && $this->key === null) {
            throw new InvalidArgumentException("La colonne « {$this->label} » n'a pas de clé : passer une closure à searchable().");
        }

        $this->searchable = true;
        $this->searchUsing = $using;

        return $this;
    }

    /** Classes CSS de l'en-tête (équivalent de addClass() de rappasoft v1). */
    public function addClass(string $classes): self
    {
        if (! preg_match(self::CSS_CLASSES, $classes)) {
            throw new InvalidArgumentException("Classes CSS invalides : {$classes}");
        }

        $this->class = trim($this->class.' '.$classes);

        return $this;
    }

    /**
     * Mise en forme de la cellule : fn ($valeur, Column $colonne, $ligne) =>
     * string|View|Htmlable|null — même ordre d'arguments que rappasoft v1.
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

    public function key(): ?string
    {
        return $this->key;
    }

    public function class(): string
    {
        return $this->class;
    }

    public function isSortable(): bool
    {
        return $this->key !== null && ($this->sortColumn !== null || $this->sortUsing !== null);
    }

    public function isSearchable(): bool
    {
        return $this->searchable;
    }

    /** Ajoute la condition de recherche de la colonne, en OR, au groupe courant. */
    public function applySearch(Builder $query, string $like): void
    {
        if ($this->searchUsing !== null) {
            $query->orWhere(function (Builder $sub) use ($like) {
                ($this->searchUsing)($sub, $like);
            });

            return;
        }

        $query->orWhere($this->key, 'like', $like);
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
        $value = $this->key === null ? null : data_get($row, $this->key);

        return $this->formatter ? ($this->formatter)($value, $this, $row) : $value;
    }
}
