<?php

namespace App\Livewire\Concerns;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Livewire\WithPagination;

/**
 * Search, sorting and pagination state for listings rendered with `x-table`.
 *
 * Bind the table with `:sort="$sort" :filter="$this->tableFilter()"` (`x-table` applies the
 * 500ms debounce to the search field). The using component declares the sortable columns
 * in `sortableColumns()`; any other column requested by the client is ignored.
 */
trait WithTableControls
{
    use WithPagination;

    public const int DEFAULT_QUANTITY = 15;

    /** Free-text search typed in the table filter. */
    public ?string $search = null;

    /** Rows per page. */
    public int $quantity = self::DEFAULT_QUANTITY;

    /**
     * Current sort, in the shape `x-table` reads and writes.
     *
     * @var array{column: string, direction: string}
     */
    public array $sort = ['column' => '', 'direction' => 'asc'];

    /**
     * Columns the client may sort by (allowlist).
     *
     * @return list<string>
     */
    abstract protected function sortableColumns(): array;

    /**
     * Sort applied on first load and whenever the client requests an invalid one.
     *
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    protected function defaultSort(): array
    {
        return ['column' => $this->sortableColumns()[0] ?? '', 'direction' => 'asc'];
    }

    /**
     * Rows-per-page options offered by the table.
     *
     * @return list<int>
     */
    protected function quantityOptions(): array
    {
        return [self::DEFAULT_QUANTITY, 30, 50, 100];
    }

    /**
     * Initialize the default sort (Livewire trait mount hook).
     */
    public function mountWithTableControls(): void
    {
        $this->sort = $this->normalizedSort($this->sort);
    }

    /**
     * Sanitize table state changed by the client and go back to the first page (Livewire trait hook).
     */
    public function updatedWithTableControls(string $property): void
    {
        $root = explode('.', $property)[0];

        if ($root === 'sort') {
            $this->sort = $this->normalizedSort($this->sort);
        }

        if ($root === 'quantity' && ! in_array($this->quantity, $this->quantityOptions(), true)) {
            $this->quantity = self::DEFAULT_QUANTITY;
        }

        if (in_array($root, ['search', 'sort', 'quantity'], true)) {
            $this->resetPage();
        }
    }

    /**
     * Sort by a column, toggling the direction when it is already the sorted one.
     * Columns outside the allowlist are ignored.
     */
    public function sortBy(string $column): void
    {
        if (! in_array($column, $this->sortableColumns(), true)) {
            return;
        }

        $direction = $this->sort['column'] === $column && $this->sort['direction'] === 'asc' ? 'desc' : 'asc';

        $this->sort = ['column' => $column, 'direction' => $direction];

        $this->resetPage();
    }

    /**
     * Filter bar configuration for `x-table`.
     *
     * @return array{search: string, quantity: string}
     */
    public function tableFilter(): array
    {
        return ['search' => 'search', 'quantity' => 'quantity'];
    }

    /**
     * Apply a case-insensitive search over the given columns (OR).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $columns
     * @return Builder<TModel>
     */
    protected function applySearch(Builder $query, array $columns): Builder
    {
        $term = trim((string) $this->search);

        if ($term === '' || $columns === []) {
            return $query;
        }

        $pattern = '%'.addcslashes($term, '\\%_').'%';

        return $query->where(function (Builder $query) use ($columns, $pattern): void {
            foreach ($columns as $column) {
                $query->orWhereLike($column, $pattern);
            }
        });
    }

    /**
     * Apply the current (already validated) sort.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function applySorting(Builder $query): Builder
    {
        $sort = $this->normalizedSort($this->sort);

        return $sort['column'] === '' ? $query : $query->orderBy($sort['column'], $sort['direction']);
    }

    /**
     * Apply search, sorting and pagination in one go.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $searchableColumns
     * @return LengthAwarePaginator<int, TModel>
     */
    protected function paginateTable(Builder $query, array $searchableColumns = []): LengthAwarePaginator
    {
        return $this->applySorting($this->applySearch($query, $searchableColumns))
            ->paginate($this->quantity)
            ->withQueryString();
    }

    /**
     * Keep a client-provided sort only when the column is allowed and the direction valid.
     *
     * @param  array<array-key, mixed>  $sort
     * @return array{column: string, direction: 'asc'|'desc'}
     */
    private function normalizedSort(array $sort): array
    {
        $column = $sort['column'] ?? null;
        $direction = $sort['direction'] ?? 'asc';

        if (! is_string($column) || ! in_array($column, $this->sortableColumns(), true)) {
            return $this->defaultSort();
        }

        return ['column' => $column, 'direction' => $direction === 'desc' ? 'desc' : 'asc'];
    }
}
