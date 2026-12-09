<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Kanban;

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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use LogicException;

/**
 * A board of records grouped into columns by one attribute, where dragging a card to another column changes it.
 *
 *   {{ Architect::kanban(Deal::class)
 *       ->groupBy('stage')
 *       ->column('lead', 'Lead')
 *       ->column('won', 'Won')
 *       ->cardTitle('name')
 *       ->onMove(fn ($deal, $stage) => $deal->update(['stage' => $stage])) }}
 *
 * This is a board for browsing and moving whole records. For editing one field's value as a board inside a form, see
 * the KanbanBoardField form control.
 *
 * Every record whose group attribute matches a declared column is shown (there is no paging); records matching none are
 * not shown. Without orderColumn() cards are listed by primary key and can only be moved between columns; with it they
 * can also be reordered inside a column and the order is saved.
 */
final class KanbanBuilder implements Htmlable
{
    use AuthorizesInteraction;

    private ?string $groupBy = null;

    /** @var array<string, string> value => label */
    private array $columns = [];

    private string|Closure $cardTitle = 'name';

    private string|Closure|null $cardSubtitle = null;

    private ?Closure $onMove = null;

    private ?string $orderColumn = null;

    /** @var list<Closure> */
    private array $scopes = [];

    private bool $disabled = false;

    private ?string $name = null;

    private ?LiveRefresh $liveRefresh = null;

    private string $ariaLabel;

    private bool $directionAwareKeyboard = false;

    /** @var class-string<Model> */
    private readonly string $model;

    /** @param  class-string<Model>  $model */
    private function __construct(string $model)
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Architect::kanban() needs an Eloquent model class, '{$model}' given.");
        }

        $this->model = $model;
        $this->ariaLabel = __('architect::architect.kanban_aria_label');
    }

    /** @param  class-string<Model>  $model */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /** The attribute whose value says which column a record is in. */
    public function groupBy(string $column): self
    {
        self::assertIdentifier($column);

        $clone = clone $this;
        $clone->groupBy = $column;

        return $clone;
    }

    /** Adds a column, in the order added. $value is what the group attribute holds for cards in it. */
    public function column(string $value, string $label): self
    {
        if (array_key_exists($value, $this->columns)) {
            throw new InvalidArgumentException("The column '{$value}' is already defined.");
        }

        $clone = clone $this;
        $clone->columns[$value] = $label;

        return $clone;
    }

    /** The heading of each card: an attribute name (default `name`) or a closure receiving the record. */
    public function cardTitle(string|Closure $title): self
    {
        $clone = clone $this;
        $clone->cardTitle = $title;

        return $clone;
    }

    /** A muted second line on each card. */
    public function cardSubtitle(string|Closure|null $subtitle): self
    {
        $clone = clone $this;
        $clone->cardSubtitle = $subtitle;

        return $clone;
    }

    /**
     * Saves a card dropped in another column: receives the record, the new column value and the old one. It must update
     * the group attribute itself; if the record is not in the new column afterwards, the move is treated as refused and the
     * card goes back. Return false to refuse a move on purpose. Without this, the group attribute is simply updated
     * (firing model events).
     *
     * @param  Closure(Model, string, string): mixed  $callback
     */
    public function onMove(Closure $callback): self
    {
        $clone = clone $this;
        $clone->onMove = $callback;

        return $clone;
    }

    /** An integer column that stores each card's position inside its column. Needed for cards to be reordered within a column. */
    public function orderColumn(?string $column): self
    {
        if ($column !== null) {
            self::assertIdentifier($column);
        }

        $clone = clone $this;
        $clone->orderColumn = $column;

        return $clone;
    }

    /**
     * Limits the board to a subset of records (one pipeline, one tenant). Called with the Eloquent query; several calls all apply.
     *
     * @param  Closure(Builder<Model>): mixed  $scope
     */
    public function scoped(Closure $scope): self
    {
        $clone = clone $this;
        $clone->scopes[] = $scope;

        return $clone;
    }

    /** Shows the board with no way to move anything. */
    public function disabled(bool $disabled = true): self
    {
        $clone = clone $this;
        $clone->disabled = $disabled;

        return $clone;
    }

    /** Sent with the `architect:kanban:moved` event so a page with several boards can tell them apart. */
    public function name(?string $name): self
    {
        $clone = clone $this;
        $clone->name = $name;

        return $clone;
    }

    /** The accessible name of the board for screen readers. */
    public function ariaLabel(string $label): self
    {
        $clone = clone $this;
        $clone->ariaLabel = $label;

        return $clone;
    }

    /** Make horizontal keyboard moves follow the board's visual direction. */
    public function directionAwareKeyboard(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->directionAwareKeyboard = $enabled;

        return $clone;
    }

    /**
     * The board's columns with their cards: value, label and records, in column order.
     *
     * @return list<array{value: string, label: string, records: Collection<int, Model>}>
     */
    public function board(): array
    {
        $this->assertComplete();

        $records = $this->orderedQuery()->whereIn((string) $this->groupBy, array_keys($this->columns))->get();
        $byColumn = $records->groupBy(fn (Model $record): string => (string) $record->getAttribute((string) $this->groupBy));

        $board = [];

        foreach ($this->columns as $value => $label) {
            $board[] = ['value' => (string) $value, 'label' => $label, 'records' => $byColumn->get((string) $value, new Collection)->values()];
        }

        return $board;
    }

    /**
     * Moves a card to a column (and, with an order column, to a position in it). Returns false, changing nothing, when
     * the card is not on the board, the column is unknown, the move was refused, or the board is disabled.
     *
     * @throws AuthorizationException
     * @throws ValidationException When onMove() rejects the move with a message.
     */
    public function move(int|string $id, string $toColumn, int $toIndex = 0): bool
    {
        $this->ensureCanInteract();
        $this->assertComplete();

        if ($this->disabled || ! array_key_exists($toColumn, $this->columns)) {
            return false;
        }

        $record = $this->scopedQuery()->whereKey($id)->whereIn((string) $this->groupBy, array_keys($this->columns))->first();

        if ($record === null) {
            return false;
        }

        $fromColumn = (string) $record->getAttribute((string) $this->groupBy);

        return DB::connection($record->getConnectionName())->transaction(function () use ($record, $id, $fromColumn, $toColumn, $toIndex): bool {
            if ($fromColumn !== $toColumn && ! $this->changeColumn($record, $id, $fromColumn, $toColumn)) {
                return false;
            }

            if ($this->orderColumn !== null) {
                $this->placeInColumn((string) $record->getKey(), $toColumn, max(0, $toIndex));
            }

            return true;
        });
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getGroupBy(): ?string
    {
        return $this->groupBy;
    }

    public function getOrderColumn(): ?string
    {
        return $this->orderColumn;
    }

    public function getAriaLabel(): string
    {
        return $this->ariaLabel;
    }

    public function hasDirectionAwareKeyboard(): bool
    {
        return $this->directionAwareKeyboard;
    }

    /** @return array<string, string> */
    public function getColumns(): array
    {
        return $this->columns;
    }

    public function isDisabled(): bool
    {
        return $this->disabled;
    }

    /** Whether the signed-in user can move cards right now. */
    public function isEditable(): bool
    {
        return ! $this->disabled && $this->canInteract();
    }

    public function titleFor(Model $record): string
    {
        return $this->resolveText($this->cardTitle, $record) ?? (string) $record->getKey();
    }

    public function subtitleFor(Model $record): ?string
    {
        return $this->cardSubtitle === null ? null : $this->resolveText($this->cardSubtitle, $record);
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
        return Blade::render('<livewire:architect-kanban :payload="$payload" />', ['payload' => $this->toPayload()]);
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
            'groupBy' => $this->groupBy,
            'columns' => $this->columns,
            'cardTitle' => $this->cardTitle,
            'cardSubtitle' => $this->cardSubtitle,
            'onMove' => $this->onMove,
            'orderColumn' => $this->orderColumn,
            'scopes' => $this->scopes,
            'disabled' => $this->disabled,
            'authorization' => $this->authorization,
            'name' => $this->name,
            'ariaLabel' => $this->ariaLabel,
            'directionAwareKeyboard' => $this->directionAwareKeyboard,
            'liveRefresh' => $this->liveRefresh?->toArray(),
        ]);
    }

    public static function fromPayload(string $payload): self
    {
        $data = ClosurePayload::decode($payload);

        $builder = self::make($data['model'])
            ->cardTitle($data['cardTitle'])
            ->cardSubtitle($data['cardSubtitle'])
            ->orderColumn($data['orderColumn'])
            ->disabled($data['disabled'])
            ->authorize($data['authorization'])
            ->name($data['name'])
            ->ariaLabel($data['ariaLabel'])
            ->directionAwareKeyboard($data['directionAwareKeyboard'] ?? false)
            ->liveRefresh($data['liveRefresh']['seconds'] ?? null, $data['liveRefresh']['pauseWhenHidden'] ?? true, $data['liveRefresh']['indicator'] ?? true);

        if ($data['groupBy'] !== null) {
            $builder = $builder->groupBy($data['groupBy']);
        }

        foreach ($data['columns'] as $value => $label) {
            $builder = $builder->column((string) $value, $label);
        }

        foreach ($data['scopes'] as $scope) {
            $builder = $builder->scoped($scope);
        }

        return $data['onMove'] === null ? $builder : $builder->onMove($data['onMove']);
    }

    protected function authorizationSubject(): string
    {
        return $this->model;
    }

    private function changeColumn(Model $record, int|string $id, string $from, string $to): bool
    {
        if ($this->onMove === null) {
            $record->setAttribute((string) $this->groupBy, $to);
            $record->save();

            return true;
        }

        if (($this->onMove)($record, $to, $from) === false) {
            return false;
        }

        $fresh = $this->scopedQuery()->whereKey($id)->first();

        return $fresh !== null && (string) $fresh->getAttribute((string) $this->groupBy) === $to;
    }

    /** Numbers the column's cards so that $id sits at $index. */
    private function placeInColumn(string $id, string $column, int $index): void
    {
        $model = new $this->model;

        /** @var array<array-key, mixed> $stored */
        $stored = $this->orderedQuery()->where((string) $this->groupBy, $column)->pluck((string) $this->orderColumn, $model->getKeyName())->all();

        $positions = [];
        $keys = [];

        foreach ($stored as $storedKey => $position) {
            $positions[(string) $storedKey] = $position;
            $keys[(string) $storedKey] = $storedKey;
        }

        $ids = array_values(array_filter(array_keys($positions), fn (string|int $other): bool => (string) $other !== $id));
        $ids = array_map('strval', $ids);
        array_splice($ids, min($index, count($ids)), 0, [$id]);

        OrderColumn::write($model, (string) $this->orderColumn, OrderColumn::changes($ids, $positions), $keys);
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
    private function orderedQuery(): Builder
    {
        $query = $this->scopedQuery()->reorder();

        if ($this->orderColumn !== null) {
            $column = $query->getQuery()->getGrammar()->wrap($this->orderColumn);

            // Cards without a position go last on every database.
            // @phpstan-ignore argument.type
            $query->orderByRaw("{$column} IS NULL")->orderBy($this->orderColumn);
        }

        return $query->orderBy($query->getModel()->getKeyName());
    }

    private function assertComplete(): void
    {
        if ($this->groupBy === null) {
            throw new LogicException('A kanban board needs groupBy() to say which attribute holds the column.');
        }

        if ($this->columns === []) {
            throw new LogicException('A kanban board needs at least one column().');
        }
    }

    private function resolveText(string|Closure $source, Model $record): ?string
    {
        $value = $source instanceof Closure ? $source($record) : data_get($record, $source);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private static function assertIdentifier(string $column): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("'{$column}' is not a valid column name.");
        }
    }
}
