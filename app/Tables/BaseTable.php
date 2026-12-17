<?php

namespace App\Tables;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * ============================================================================
 *  TABLE MAISON — remplaçante de rappasoft/laravel-livewire-tables v1
 * ============================================================================
 *
 * Même rendu que le thème Tailwind de rappasoft (les vues de resources/views/
 * tables en sont la copie), mais sans dépendance externe.
 *
 * Une table concrète fournit query(), columns() et, au besoin, filters(),
 * applySearch(), defaultSort() et bulkActions().
 *
 * ----------------------------------------------------------------------------
 *  LA RÈGLE DE SÉCURITÉ : TOUT ÉTAT PUBLIC EST UNE SAISIE DU NAVIGATEUR
 * ----------------------------------------------------------------------------
 *
 * Livewire laisse le navigateur écrire n'importe quelle propriété publique, pas
 * seulement via les boutons prévus. On ne fait donc confiance à AUCUNE d'elles :
 * chaque valeur est revalidée au moment de construire la requête
 * (searchTerm(), activeFilters(), sortState(), perPageValue(), selectedIds()),
 * quel que soit le chemin par lequel elle a été posée.
 *
 *   - recherche : chaîne tronquée, jokers LIKE (% et _) neutralisés, liée en paramètre ;
 *   - tri       : clé cherchée dans columns(), sens réduit à asc/desc ;
 *   - filtres   : seules les clés de filters(), valeurs converties par Filter::sanitize() ;
 *   - pagination: liste fermée PER_PAGE_ACCEPTED ;
 *   - sélection : entiers, plafonnés, et toujours recoupés avec query() avant usage ;
 *   - $locked   : propriétés que le navigateur n'a pas le droit de modifier du tout.
 *
 * Le cloisonnement (coopérative, délégation, campagne) se fait dans query(),
 * côté serveur, jamais dans un filtre que l'interface pourrait retirer.
 */
abstract class BaseTable extends Component
{
    use WithPagination;

    public const PER_PAGE_ACCEPTED = [10, 25, 50];
    public const SEARCH_MAX_LENGTH = 100;
    public const SELECTION_MAX = 1000;

    public $search = '';
    public $filters = [];
    public $sortField = null;
    public $sortDirection = 'asc';
    public $perPage = 10;
    public $selected = [];
    public $selectPage = false;

    /**
     * Propriétés publiques en lecture seule pour le navigateur (identifiant de
     * coopérative, de campagne…). Équivalent de l'attribut #[Locked] de
     * Livewire 3, qui le remplacera après la migration.
     *
     * @var string[]
     */
    protected array $locked = [];

    protected string $emptyMessage = 'No items found. Try to broaden your search.';

    /** false : toutes les lignes sur une page, sans choix du nombre par page. */
    protected bool $paginate = true;

    abstract protected function query(): Builder;

    /** @return Column[] */
    abstract protected function columns(): array;

    /** @return Filter[] */
    protected function filters(): array
    {
        return [];
    }

    /** Méthode publique => libellé. Chaque méthode vérifie ELLE-MÊME les droits. */
    protected function bulkActions(): array
    {
        return [];
    }

    /** Choix proposés pour le nombre de lignes par page ; le premier est la valeur de repli. */
    protected function perPageOptions(): array
    {
        return self::PER_PAGE_ACCEPTED;
    }

    /**
     * Recherche globale ; $like est déjà échappé et entouré de %. Par défaut,
     * les colonnes déclarées searchable(), réunies par des OR dans un groupe.
     */
    protected function applySearch(Builder $query, string $like): void
    {
        $columns = array_filter($this->columns(), fn (Column $column) => $column->isSearchable());

        if ($columns === []) {
            return;
        }

        $query->where(function (Builder $group) use ($columns, $like) {
            foreach ($columns as $column) {
                $column->applySearch($group, $like);
            }
        });
    }

    protected function hasSearch(): bool
    {
        return true;
    }

    protected function defaultSort(Builder $query): void
    {
    }

    // ------------------------------------------------------------------
    //  Cycle de vie Livewire
    // ------------------------------------------------------------------

    public function updating($name, $value): void
    {
        $root = Str::before($name, '.');

        if (in_array($root, $this->locked, true)) {
            throw new LockedPropertyException(static::class, $root);
        }
    }

    public function updated($name): void
    {
        $root = Str::before($name, '.');

        if (in_array($root, ['search', 'filters', 'perPage'], true)) {
            $this->resetPage();
            $this->resetBulk();
        }
    }

    public function updatedSelectPage($value): void
    {
        $this->selected = $value
            ? $this->rows()->getCollection()->modelKeys()
            : [];
    }

    // ------------------------------------------------------------------
    //  Actions appelées par les vues
    // ------------------------------------------------------------------

    /** asc → desc → aucun tri, comme rappasoft. */
    public function sortBy($key): void
    {
        if ($this->sortableColumn($key) === null) {
            return;
        }

        if ($this->sortField !== $key) {
            $this->sortField = $key;
            $this->sortDirection = 'asc';
        } elseif ($this->sortDirection === 'asc') {
            $this->sortDirection = 'desc';
        } else {
            $this->resetSorts();
        }
    }

    public function resetSorts(): void
    {
        $this->sortField = null;
        $this->sortDirection = 'asc';
    }

    public function removeFilter($key): void
    {
        if (is_string($key)) {
            unset($this->filters[$key]);
        }

        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->filters = [];
        $this->resetPage();
    }

    public function resetBulk(): void
    {
        $this->selected = [];
        $this->selectPage = false;
    }

    // ------------------------------------------------------------------
    //  Lecture validée de l'état public
    // ------------------------------------------------------------------

    protected function searchTerm(): string
    {
        if (! $this->hasSearch() || ! is_string($this->search)) {
            return '';
        }

        return trim(mb_substr($this->search, 0, self::SEARCH_MAX_LENGTH));
    }

    /** « 50%_off » cherche littéralement « 50%_off », pas « 50 n'importe quoi ». */
    protected function like(string $term): string
    {
        return '%'.$this->likeExact($term).'%';
    }

    /**
     * Le terme échappé pour LIKE, sans joker : valeur entière exacte. Préféré à
     * « = » sur une colonne numérique : SQL Server (production) lève une erreur
     * de conversion sur « amount = 'abc' », alors que LIKE compare en texte.
     */
    protected function likeExact(string $term): string
    {
        // SQL Server (production) n'a pas d'échappement par « \ » dans LIKE :
        // il faut des crochets. MySQL/MariaDB (local) échappe par « \ ».
        // Connexion par défaut : celle des modèles de l'application. Ne PAS
        // passer par query(), qui peut elle-même appeler like() (récursion).
        if (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'sqlsrv') {
            return str_replace(['[', '%', '_'], ['[[]', '[%]', '[_]'], $term);
        }

        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
    }

    /** @return array<string, mixed> clé => valeur validée, filtres actifs seulement */
    protected function activeFilters(): array
    {
        $raw = is_array($this->filters) ? $this->filters : [];
        $active = [];

        foreach ($this->filters() as $filter) {
            $value = $filter->sanitize($raw[$filter->key()] ?? null);

            if ($value !== null) {
                $active[$filter->key()] = $value;
            }
        }

        return $active;
    }

    /**
     * Valeur VALIDÉE d'un filtre, pour une query() qui l'applique elle-même
     * (Filter::handledInQuery()). Une date est rendue au format « Y-m-d ».
     *
     * @return mixed null si le filtre est absent ou invalide
     */
    protected function filterValue(string $key)
    {
        $value = $this->activeFilters()[$key] ?? null;

        return $value instanceof \Carbon\Carbon ? $value->toDateString() : $value;
    }

    protected function sortableColumn($key): ?Column
    {
        if (! is_string($key)) {
            return null;
        }

        foreach ($this->columns() as $column) {
            if ($column->key() === $key && $column->isSortable()) {
                return $column;
            }
        }

        return null;
    }

    /** @return array{0: ?Column, 1: string} */
    protected function sortState(): array
    {
        $direction = $this->sortDirection === 'desc' ? 'desc' : 'asc';

        return [$this->sortableColumn($this->sortField), $direction];
    }

    protected function perPageValue(): int
    {
        $perPage = filter_var($this->perPage, FILTER_VALIDATE_INT);

        $options = $this->perPageOptions();

        return in_array($perPage, $options, true) ? $perPage : $options[0];
    }

    /**
     * Identifiants cochés, au format de la clé du modèle : entiers positifs pour
     * une clé auto-incrémentée, UUID (ou identifiant alphanumérique) sinon.
     *
     * @return array<int|string>
     */
    protected function selectedIds(): array
    {
        $raw = is_array($this->selected) ? $this->selected : [];
        $model = $this->query()->getModel();
        $integerKey = $model->getIncrementing() && in_array($model->getKeyType(), ['int', 'integer'], true);

        $ids = [];
        foreach ($raw as $id) {
            if (! is_string($id) && ! is_int($id)) {
                continue;
            }

            $id = (string) $id;

            if ($integerKey && ctype_digit($id) && ltrim($id, '0') !== '') {
                $ids[] = (int) $id;
            } elseif (! $integerKey && preg_match('/^[A-Za-z0-9-]{1,64}$/', $id)) {
                $ids[] = $id;
            }
        }

        return array_slice(array_values(array_unique($ids)), 0, self::SELECTION_MAX);
    }

    // ------------------------------------------------------------------
    //  Requête
    // ------------------------------------------------------------------

    /** query() + recherche + filtres + tri, tous validés. */
    protected function builder(): Builder
    {
        $query = $this->query();

        $term = $this->searchTerm();
        if ($term !== '') {
            $this->applySearch($query, $this->like($term));
        }

        $filters = collect($this->filters())->keyBy(fn (Filter $filter) => $filter->key());
        foreach ($this->activeFilters() as $key => $value) {
            $filters[$key]->applyTo($query, $value);
        }

        [$column, $direction] = $this->sortState();
        if ($column !== null) {
            $column->applySort($query, $direction);
        } else {
            $this->defaultSort($query);
        }

        return $query;
    }

    /** Nom de rappasoft v1, pour les tables reprises. */
    protected function selectedKeys(): array
    {
        return $this->selectedIds();
    }

    /** Lignes cochées, RECOUPÉES avec query() : impossible de viser une ligne hors du périmètre. */
    protected function selectedRowsQuery(): Builder
    {
        $query = $this->builder();

        return $query->whereKey($this->selectedIds());
    }

    protected function rows(): LengthAwarePaginator
    {
        if ($this->paginate) {
            return $this->builder()->paginate($this->perPageValue());
        }

        $all = $this->builder()->get();

        return new \Illuminate\Pagination\LengthAwarePaginator($all, $all->count(), max($all->count(), 1), 1);
    }

    public function render()
    {
        [$sortColumn, $sortDirection] = $this->sortState();
        $bulkActions = $this->bulkActions();

        return view('tables.datatable', [
            'rows' => $this->rows(),
            'columns' => $this->columns(),
            'filterDefinitions' => $this->filters(),
            'activeFilters' => $this->activeFilters(),
            'sortColumn' => $sortColumn,
            'sortDirection' => $sortDirection,
            'bulkActions' => $bulkActions,
            'showSearch' => $this->hasSearch(),
            'perPageAccepted' => $this->perPageOptions(),
            'paginate' => $this->paginate,
            'emptyMessage' => $this->emptyMessage,
            'colspan' => count($this->columns()) + (count($bulkActions) ? 1 : 0),
        ]);
    }
}
