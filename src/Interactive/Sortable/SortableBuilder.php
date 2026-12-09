<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Sortable;

use Closure;
use Entelechy\Architect\Interactive\Support\AuthorizesInteraction;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Interactive\Support\OrderColumn;
use Entelechy\Architect\Support\LiveRefresh;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;

/**
 * A list of records the user reorders by dragging; the new order is saved to the record's own order column.
 *
 *   {{ Architect::sortable(Category::class)->orderColumn('sort_order')->label('name')
 *       ->scoped(fn ($query) => $query->where('parent_id', 3)) }}
 *
 * Every record in scope is shown (there is no paging), in order-column order. On a drop the browser sends the whole new
 * order; the server checks that it is exactly the records currently in scope, then writes the changed positions in
 * one UPDATE per 500 rows, inside a transaction. If the list changed under the user (a record was added or removed
 * elsewhere), nothing is written and the list is refreshed.
 *
 * The write is a plain query: it does not fire model events and does not touch `updated_at`.
 */
final class SortableBuilder implements Htmlable
{
    use AuthorizesInteraction;

    private string $orderColumn = 'sort_order';

    /** @var list<Closure> */
    private array $scopes = [];

    private string|Closure $label = 'name';

    private string|Closure|null $description = null;

    private bool $handle = true;

    private int $startAt = 1;

    private bool $disabled = false;

    private ?Closure $onReordered = null;

    private ?LiveRefresh $liveRefresh = null;

    private string $ariaLabel;

    private ?string $name = null;

    /** @var class-string<Model> */
    private readonly string $model;

    /** @param  class-string<Model>  $model */
    private function __construct(string $model)
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Architect::sortable() needs an Eloquent model class, '{$model}' given.");
        }

        $this->model = $model;
        $this->ariaLabel = __('architect::architect.sortable_aria_label');
    }

    /** @param  class-string<Model>  $model */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /** The integer column that stores the position. It must exist and be nullable or default to a number. Default 'sort_order'. */
    public function orderColumn(string $column): self
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("'{$column}' is not a valid column name.");
        }

        $clone = clone $this;
        $clone->orderColumn = $column;

        return $clone;
    }

    /**
     * Limits the list to a subset (a parent's children, one tenant's rows). Called with the Eloquent query. Several calls
     * all apply. Only records in scope are shown, and only they can be reordered.
     *
     * @param  Closure(Builder<Model>): mixed  $scope
     */
    public function scoped(Closure $scope): self
    {
        $clone = clone $this;
        $clone->scopes[] = $scope;

        return $clone;
    }

    /** What each row shows: an attribute name, or a closure receiving the record and returning text. */
    public function label(string|Closure $label): self
    {
        $clone = clone $this;
        $clone->label = $label;

        return $clone;
    }

    /** A second, muted line under the label. */
    public function description(string|Closure|null $description): self
    {
        $clone = clone $this;
        $clone->description = $description;

        return $clone;
    }

    /** With a handle (the default) only the grip starts a drag; without one the whole row is draggable. */
    public function handle(bool $handle = true): self
    {
        $clone = clone $this;
        $clone->handle = $handle;

        return $clone;
    }

    /** The position given to the first row. Default 1. */
    public function startAt(int $position): self
    {
        $clone = clone $this;
        $clone->startAt = $position;

        return $clone;
    }

    /** Shows the list in order with no way to change it. */
    public function disabled(bool $disabled = true): self
    {
        $clone = clone $this;
        $clone->disabled = $disabled;

        return $clone;
    }

    /**
     * Runs after a new order has been saved, with the ordered list of ids.
     *
     * @param  Closure(list<int|string>): mixed  $callback
     */
    public function onReordered(Closure $callback): self
    {
        $clone = clone $this;
        $clone->onReordered = $callback;

        return $clone;
    }

    /** Names the list; the name is sent with the `architect:sortable:reordered` event so a page with several lists can tell them apart. */
    public function name(?string $name): self
    {
        $clone = clone $this;
        $clone->name = $name;

        return $clone;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    /** The accessible name of the list for screen readers. */
    public function ariaLabel(string $label): self
    {
        $clone = clone $this;
        $clone->ariaLabel = $label;

        return $clone;
    }

    /** @return Collection<int, Model> */
    public function records(): Collection
    {
        return $this->query()->get();
    }

    /**
     * Saves a new order. Returns false, writing nothing, when $orderedIds is not exactly the records currently in scope.
     *
     * @param  list<mixed>  $orderedIds
     *
     * @throws AuthorizationException
     */
    public function reorder(array $orderedIds): bool
    {
        $this->ensureCanInteract();

        if ($this->disabled) {
            return false;
        }

        $ids = [];

        foreach ($orderedIds as $id) {
            if (! is_scalar($id)) {
                throw new InvalidArgumentException('Ids must be strings or numbers.');
            }

            $ids[] = (string) $id;
        }

        if (count($ids) !== count(array_unique($ids))) {
            return false;
        }

        $model = new $this->model;
        $key = $model->getKeyName();

        /** @var array<array-key, mixed> $stored */
        $stored = $this->scopedQuery()->reorder()->pluck($this->orderColumn, $key)->all();

        $positions = [];
        $keys = [];

        foreach ($stored as $storedKey => $position) {
            $positions[(string) $storedKey] = $position;
            $keys[(string) $storedKey] = $storedKey;
        }

        if (count($ids) !== count($positions) || array_diff_key(array_flip($ids), $positions) !== []) {
            return false;
        }

        OrderColumn::write($model, $this->orderColumn, OrderColumn::changes($ids, $positions, $this->startAt), $keys);

        if ($this->onReordered !== null) {
            ($this->onReordered)(array_map(fn (string $id): int|string => $keys[$id], $ids));
        }

        return true;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getOrderColumn(): string
    {
        return $this->orderColumn;
    }

    public function hasHandle(): bool
    {
        return $this->handle;
    }

    public function isDisabled(): bool
    {
        return $this->disabled;
    }

    public function getAriaLabel(): string
    {
        return $this->ariaLabel;
    }

    /** Whether the signed-in user can change the order right now. */
    public function isEditable(): bool
    {
        return ! $this->disabled && $this->canInteract();
    }

    public function labelFor(Model $record): string
    {
        return $this->resolveText($this->label, $record) ?? (string) $record->getKey();
    }

    public function descriptionFor(Model $record): ?string
    {
        return $this->description === null ? null : $this->resolveText($this->description, $record);
    }

    /**
     * Re-reads the data every $seconds, but only while the browser tab is visible and online (it catches up at once when shown
     * again), waiting longer after failed refreshes and holding off while the user is dragging or typing. Shows "Updated 12 s ago"
     * with a pause button. See Live Refresh.
     *
     * @param  int  $seconds  Seconds between refreshes; 5 or more.
     */
    public function liveRefresh(?int $seconds, bool $pauseWhenHidden = true, bool $indicator = true): self
    {
        $clone = clone $this;
        $clone->liveRefresh = $seconds === null ? null : LiveRefresh::make($seconds, $pauseWhenHidden, $indicator);

        return $clone;
    }

    public function getLiveRefresh(): ?LiveRefresh
    {
        return $this->liveRefresh;
    }

    public function render(): string
    {
        return Blade::render('<livewire:architect-sortable :payload="$payload" />', ['payload' => $this->toPayload()]);
    }

    public function toHtml(): string
    {
        return $this->render();
    }

    public function __toString(): string
    {
        return $this->render();
    }

    public function toPayload(): string
    {
        return ClosurePayload::encode([
            'model' => $this->model,
            'orderColumn' => $this->orderColumn,
            'scopes' => $this->scopes,
            'label' => $this->label,
            'description' => $this->description,
            'handle' => $this->handle,
            'startAt' => $this->startAt,
            'disabled' => $this->disabled,
            'onReordered' => $this->onReordered,
            'authorization' => $this->authorization,
            'ariaLabel' => $this->ariaLabel,
            'liveRefresh' => $this->liveRefresh?->toArray(),
            'name' => $this->name,
        ]);
    }

    public static function fromPayload(string $payload): self
    {
        $data = ClosurePayload::decode($payload);

        $builder = self::make($data['model'])
            ->orderColumn($data['orderColumn'])
            ->label($data['label'])
            ->description($data['description'])
            ->handle($data['handle'])
            ->startAt($data['startAt'])
            ->disabled($data['disabled'])
            ->authorize($data['authorization'])
            ->ariaLabel($data['ariaLabel'])
            ->liveRefresh($data['liveRefresh']['seconds'] ?? null, $data['liveRefresh']['pauseWhenHidden'] ?? true, $data['liveRefresh']['indicator'] ?? true)
            ->name($data['name']);

        foreach ($data['scopes'] as $scope) {
            $builder = $builder->scoped($scope);
        }

        return $data['onReordered'] === null ? $builder : $builder->onReordered($data['onReordered']);
    }

    protected function authorizationSubject(): string
    {
        return $this->model;
    }

    /** @return Builder<Model> */
    private function scopedQuery(): Builder
    {
        $query = (new $this->model)->newQuery();

        foreach ($this->scopes as $scope) {
            $scope($query);
        }

        return $query;
    }

    /** @return Builder<Model> */
    private function query(): Builder
    {
        $query = $this->scopedQuery();
        $column = $query->getQuery()->getGrammar()->wrap($this->orderColumn);

        // Rows without a position go last on every database, then ties fall back to the key so the order is stable.
        // The column name is validated and wrapped by the grammar, so the interpolation is safe.
        // @phpstan-ignore argument.type
        return $query->reorder()->orderByRaw("{$column} IS NULL")->orderBy($this->orderColumn)->orderBy($query->getModel()->getKeyName());
    }

    private function resolveText(string|Closure $source, Model $record): ?string
    {
        $value = $source instanceof Closure ? $source($record) : data_get($record, $source);

        return $value === null || $value === '' ? null : (string) $value;
    }
}
