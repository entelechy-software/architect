<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Calendar;

use Carbon\CarbonImmutable;
use Closure;
use DateTimeInterface;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Support\LocaleFormatter;
use Entelechy\Architect\Support\LiveRefresh;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Blade;
use InvalidArgumentException;
use LogicException;

/**
 * A month, week or day calendar that plots records on the days they fall on.
 *
 *   {{ Architect::calendar(Appointment::class)
 *       ->dateColumn('scheduled_at')
 *       ->view('week')
 *       ->eventTitle(fn ($appointment) => $appointment->member->name)
 *       ->eventColor(fn ($appointment) => $appointment->status_color)
 *       ->onEventClick(fn ($appointment) => redirect()->route('appointments.show', $appointment)) }}
 *
 * Only the records in the visible range are queried (one query per page change), up to 1000 of them. Dates are read through
 * the model, so they are in the app's timezone; the calendar does not convert between timezones.
 * It browses and opens records; it does not create them or drag them to new times.
 */
final class CalendarBuilder implements Htmlable
{
    public const VIEWS = ['month', 'week', 'day'];

    public const COLORS = ['primary', 'success', 'warning', 'danger', 'info', 'gray'];

    public const MAX_EVENTS = 1000;

    private ?string $dateColumn = null;

    private ?string $endColumn = null;

    private int $defaultDuration = 60;

    private string $view = 'month';

    /** @var list<string> */
    private array $views = self::VIEWS;

    private ?string $date = null;

    private int $weekStartsOn = 1;

    private int $hoursFrom = 0;

    private int $hoursTo = 24;

    private string|Closure $eventTitle = 'name';

    private string|Closure|null $eventColor = null;

    private string|Closure|null $allDay = null;

    private ?Closure $onEventClick = null;

    private ?Closure $onDateClick = null;

    /** @var list<Closure> */
    private array $scopes = [];

    private int $maxPerDay = 3;

    private ?string $name = null;

    private string $ariaLabel;

    private ?LiveRefresh $liveRefresh = null;

    /** @var class-string<Model> */
    private readonly string $model;

    /** @param  class-string<Model>  $model */
    private function __construct(string $model)
    {
        if (! class_exists($model) || ! is_subclass_of($model, Model::class)) {
            throw new InvalidArgumentException("Architect::calendar() needs an Eloquent model class, '{$model}' given.");
        }

        $this->model = $model;
        $this->ariaLabel = __('architect::architect.calendar_aria_label');
    }

    /** @param  class-string<Model>  $model */
    public static function make(string $model): self
    {
        return new self($model);
    }

    /** The column holding when the record starts (a date or datetime). Required. */
    public function dateColumn(string $column): self
    {
        self::assertIdentifier($column);

        $clone = clone $this;
        $clone->dateColumn = $column;

        return $clone;
    }

    /** An optional column holding when the record ends; without it an event lasts defaultDuration() minutes. */
    public function endColumn(?string $column): self
    {
        if ($column !== null) {
            self::assertIdentifier($column);
        }

        $clone = clone $this;
        $clone->endColumn = $column;

        return $clone;
    }

    /** Minutes an event lasts when there is no end column or no end value. Default 60. */
    public function defaultDuration(int $minutes): self
    {
        if ($minutes < 1 || $minutes > 1440) {
            throw new InvalidArgumentException("The default duration must be between 1 and 1440 minutes, {$minutes} given.");
        }

        $clone = clone $this;
        $clone->defaultDuration = $minutes;

        return $clone;
    }

    /** The view shown first: 'month' (default), 'week' or 'day'. */
    public function view(string $view): self
    {
        self::assertView($view);

        $clone = clone $this;
        $clone->view = $view;

        return $clone;
    }

    /**
     * The views the user can switch between. The first view shown must be one of them.
     *
     * @param  list<string>  $views
     */
    public function views(array $views): self
    {
        $views = array_values(array_unique($views));

        if ($views === []) {
            throw new InvalidArgumentException('A calendar needs at least one view.');
        }

        foreach ($views as $view) {
            self::assertView($view);
        }

        $clone = clone $this;
        $clone->views = $views;
        $clone->view = in_array($clone->view, $views, true) ? $clone->view : $views[0];

        return $clone;
    }

    /** The date the calendar opens on (any day in the period). Default today. */
    public function date(string|DateTimeInterface|null $date): self
    {
        $clone = clone $this;
        $clone->date = $date === null ? null : CarbonImmutable::parse($date)->toDateString();

        return $clone;
    }

    /** The first day of the week: 0 is Sunday, 1 is Monday (the default) ... 6 is Saturday. */
    public function weekStartsOn(int $day): self
    {
        if ($day < 0 || $day > 6) {
            throw new InvalidArgumentException("The week can start on 0 (Sunday) to 6 (Saturday), {$day} given.");
        }

        $clone = clone $this;
        $clone->weekStartsOn = $day;

        return $clone;
    }

    /** The hours the week and day views show, such as hours(8, 18) for 8:00 to 18:00. Default the whole day. */
    public function hours(int $from, int $to): self
    {
        if ($from < 0 || $to > 24 || $to - $from < 1) {
            throw new InvalidArgumentException("hours() needs a range inside 0 to 24 of at least one hour, {$from} to {$to} given.");
        }

        $clone = clone $this;
        $clone->hoursFrom = $from;
        $clone->hoursTo = $to;

        return $clone;
    }

    /** The text of each event: an attribute name (default `name`) or a closure receiving the record. */
    public function eventTitle(string|Closure $title): self
    {
        $clone = clone $this;
        $clone->eventTitle = $title;

        return $clone;
    }

    /**
     * The colour of each event: one of primary, success, warning, danger, info, gray, or a hex colour such as '#7c3aed';
     * an attribute name or a closure receiving the record may return either. Anything else is ignored.
     */
    public function eventColor(string|Closure|null $color): self
    {
        $clone = clone $this;
        $clone->eventColor = $color;

        return $clone;
    }

    /**
     * Marks events as all-day (shown in the all-day row, and for an end column the last day counts). An attribute name holding a
     * boolean or a closure receiving the record. By default a record is all-day when its date column is cast to `date`.
     */
    public function allDay(string|Closure|null $allDay): self
    {
        $clone = clone $this;
        $clone->allDay = $allDay;

        return $clone;
    }

    /**
     * Runs on the server when an event is chosen, with its record; return a redirect to leave the page.
     *
     * @param  Closure(Model): mixed  $callback
     */
    public function onEventClick(Closure $callback): self
    {
        $clone = clone $this;
        $clone->onEventClick = $callback;

        return $clone;
    }

    /**
     * Runs on the server when an empty part of a day is chosen, with a CarbonImmutable (the day, or in the week and day views
     * the clicked half hour). Without it, choosing a day opens that day's view.
     *
     * @param  Closure(CarbonImmutable): mixed  $callback
     */
    public function onDateClick(Closure $callback): self
    {
        $clone = clone $this;
        $clone->onDateClick = $callback;

        return $clone;
    }

    /**
     * Limits the calendar to a subset of records. Called with the Eloquent query; several calls all apply.
     *
     * @param  Closure(Builder<Model>): mixed  $scope
     */
    public function scoped(Closure $scope): self
    {
        $clone = clone $this;
        $clone->scopes[] = $scope;

        return $clone;
    }

    /** How many events a month cell lists before "+N more". Default 3. */
    public function maxEventsPerDay(int $max): self
    {
        if ($max < 1 || $max > 20) {
            throw new InvalidArgumentException("maxEventsPerDay must be between 1 and 20, {$max} given.");
        }

        $clone = clone $this;
        $clone->maxPerDay = $max;

        return $clone;
    }

    /** Sent with the `architect:calendar:event` and `architect:calendar:date` events so a page with several calendars can tell them apart. */
    public function name(?string $name): self
    {
        $clone = clone $this;
        $clone->name = $name;

        return $clone;
    }

    /** The accessible name of the calendar for screen readers. */
    public function ariaLabel(string $label): self
    {
        $clone = clone $this;
        $clone->ariaLabel = $label;

        return $clone;
    }

    /**
     * Everything a view needs to draw $view around $focus: the period's title, its days with their events, and for the
     * week and day views each event's place in the time grid.
     *
     * @return array<string, mixed>
     */
    public function layout(string $view, CarbonImmutable $focus): array
    {
        self::assertView($view);
        $this->assertComplete();

        $days = match ($view) {
            'month' => CalendarLayout::monthDays($focus, $this->weekStartsOn),
            'week' => CalendarLayout::weekDays($focus, $this->weekStartsOn),
            default => [$focus->startOfDay()],
        };

        [$events, $truncated] = $this->eventsBetween($days[0], $days[count($days) - 1]->endOfDay());

        $layout = [
            'view' => $view,
            'title' => $this->titleFor($view, $focus, $days),
            'truncated' => $truncated,
            'focus' => $focus->toDateString(),
            'prev' => $this->shift($view, $focus, -1)->toDateString(),
            'next' => $this->shift($view, $focus, 1)->toDateString(),
        ];

        return $view === 'month' ? $layout + $this->monthLayout($focus, $days, $events) : $layout + $this->gridLayout($days, $events);
    }

    /** The record behind an event, if it is in scope. */
    public function find(int|string $id): ?Model
    {
        return $this->scopedQuery()->whereKey($id)->first();
    }

    /**
     * Runs onEventClick() for a record. Returns false when it is not in scope; $result receives the callback's return value.
     */
    public function selectEvent(int|string $id, mixed &$result = null): bool
    {
        $record = $this->find($id);

        if ($record === null) {
            return false;
        }

        $result = $this->onEventClick === null ? null : ($this->onEventClick)($record);

        return true;
    }

    /** Runs onDateClick(); returns false when there is no such callback. $result receives its return value. */
    public function selectDate(CarbonImmutable $date, mixed &$result = null): bool
    {
        if ($this->onDateClick === null) {
            return false;
        }

        $result = ($this->onDateClick)($date);

        return true;
    }

    public function getModel(): string
    {
        return $this->model;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function getAriaLabel(): string
    {
        return $this->ariaLabel;
    }

    public function getView(): string
    {
        return $this->view;
    }

    /** @return list<string> */
    public function getViews(): array
    {
        return $this->views;
    }

    public function getDate(): ?string
    {
        return $this->date;
    }

    public function getWeekStartsOn(): int
    {
        return $this->weekStartsOn;
    }

    /** @return array{0: int, 1: int} */
    public function getHours(): array
    {
        return [$this->hoursFrom, $this->hoursTo];
    }

    public function hasDateHandler(): bool
    {
        return $this->onDateClick !== null;
    }

    public function hasEventHandler(): bool
    {
        return $this->onEventClick !== null;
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
        return Blade::render('<livewire:architect-calendar :payload="$payload" />', ['payload' => $this->toPayload()]);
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
            'dateColumn' => $this->dateColumn,
            'endColumn' => $this->endColumn,
            'defaultDuration' => $this->defaultDuration,
            'view' => $this->view,
            'views' => $this->views,
            'date' => $this->date,
            'weekStartsOn' => $this->weekStartsOn,
            'hoursFrom' => $this->hoursFrom,
            'hoursTo' => $this->hoursTo,
            'eventTitle' => $this->eventTitle,
            'eventColor' => $this->eventColor,
            'allDay' => $this->allDay,
            'onEventClick' => $this->onEventClick,
            'onDateClick' => $this->onDateClick,
            'scopes' => $this->scopes,
            'maxPerDay' => $this->maxPerDay,
            'name' => $this->name,
            'ariaLabel' => $this->ariaLabel,
            'liveRefresh' => $this->liveRefresh?->toArray(),
        ]);
    }

    public static function fromPayload(string $payload): self
    {
        $data = ClosurePayload::decode($payload);

        $builder = self::make($data['model'])
            ->endColumn($data['endColumn'])
            ->defaultDuration($data['defaultDuration'])
            ->views($data['views'])
            ->view($data['view'])
            ->date($data['date'])
            ->weekStartsOn($data['weekStartsOn'])
            ->hours($data['hoursFrom'], $data['hoursTo'])
            ->eventTitle($data['eventTitle'])
            ->eventColor($data['eventColor'])
            ->allDay($data['allDay'])
            ->maxEventsPerDay($data['maxPerDay'])
            ->name($data['name'])
            ->ariaLabel($data['ariaLabel'])
            ->liveRefresh($data['liveRefresh']['seconds'] ?? null, $data['liveRefresh']['pauseWhenHidden'] ?? true, $data['liveRefresh']['indicator'] ?? true);

        if ($data['dateColumn'] !== null) {
            $builder = $builder->dateColumn($data['dateColumn']);
        }

        foreach ($data['scopes'] as $scope) {
            $builder = $builder->scoped($scope);
        }

        if ($data['onEventClick'] !== null) {
            $builder = $builder->onEventClick($data['onEventClick']);
        }

        return $data['onDateClick'] === null ? $builder : $builder->onDateClick($data['onDateClick']);
    }

    /** One period back (-1) or forward (+1), clamped so the month does not overflow (31 Jan + 1 month is 28 Feb). */
    public function shift(string $view, CarbonImmutable $from, int $direction): CarbonImmutable
    {
        return match ($view) {
            'month' => $direction < 0 ? $from->subMonthNoOverflow() : $from->addMonthNoOverflow(),
            'week' => $from->addWeeks($direction),
            default => $from->addDays($direction),
        };
    }

    /**
     * @param  list<CarbonImmutable>  $days
     * @param  list<array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    private function monthLayout(CarbonImmutable $focus, array $days, array $events): array
    {
        $today = CarbonImmutable::today();
        $weeks = [];

        foreach (array_chunk($days, 7) as $week) {
            $row = [];

            foreach ($week as $day) {
                $onDay = $this->eventsOn($events, $day);
                $row[] = [
                    'date' => $day->toDateString(),
                    'day' => $day->day,
                    'label' => $day->translatedFormat('l, F j, Y'),
                    'inMonth' => $day->month === $focus->month,
                    'isToday' => $day->isSameDay($today),
                    'events' => array_slice($onDay, 0, $this->maxPerDay),
                    'more' => max(0, count($onDay) - $this->maxPerDay),
                ];
            }

            $weeks[] = $row;
        }

        return [
            'weekdays' => array_map(fn (CarbonImmutable $d): array => ['short' => $d->translatedFormat('D'), 'long' => $d->translatedFormat('l')], array_slice($days, 0, 7)),
            'weeks' => $weeks,
        ];
    }

    /**
     * @param  list<CarbonImmutable>  $days
     * @param  list<array<string, mixed>>  $events
     * @return array<string, mixed>
     */
    private function gridLayout(array $days, array $events): array
    {
        $today = CarbonImmutable::today();
        $gridStart = $this->hoursFrom * 60;
        $gridEnd = $this->hoursTo * 60;
        $total = $gridEnd - $gridStart;
        $columns = [];

        foreach ($days as $day) {
            $onDay = $this->eventsOn($events, $day);
            $allDay = array_values(array_filter($onDay, fn (array $e): bool => $e['allDay']));
            $timed = [];
            $outside = 0;

            foreach ($onDay as $event) {
                if ($event['allDay']) {
                    continue;
                }

                $startMin = max(0, (int) $day->startOfDay()->diffInMinutes($event['start'], false));
                $endMin = min(1440, (int) $day->startOfDay()->diffInMinutes($event['end'], false));
                $endMin = max($endMin, $startMin + 15);

                if ($endMin <= $gridStart || $startMin >= $gridEnd) {
                    $outside++;

                    continue;
                }

                $startMin = max($startMin, $gridStart);
                $endMin = min($endMin, $gridEnd);
                $timed[] = $event + ['startMin' => $startMin, 'endMin' => $endMin];
            }

            $lanes = CalendarLayout::lanes(array_map(fn (array $e): array => ['start' => $e['startMin'], 'end' => $e['endMin']], $timed));

            foreach ($timed as $i => $event) {
                $timed[$i]['top'] = round(($event['startMin'] - $gridStart) / $total * 100, 3);
                $timed[$i]['height'] = round(($event['endMin'] - $event['startMin']) / $total * 100, 3);
                $timed[$i]['lane'] = $lanes[$i]['lane'];
                $timed[$i]['lanes'] = $lanes[$i]['lanes'];
            }

            $columns[] = [
                'date' => $day->toDateString(),
                'weekday' => $day->translatedFormat('D'),
                'day' => $day->day,
                'label' => $day->translatedFormat('l, F j, Y'),
                'isToday' => $day->isSameDay($today),
                'allDay' => $allDay,
                'timed' => $timed,
                'outside' => $outside,
            ];
        }

        $hours = [];

        for ($h = $this->hoursFrom; $h < $this->hoursTo; $h++) {
            $hours[] = [
                'hour' => $h,
                'label' => CarbonImmutable::today()->settings(['locale' => LocaleFormatter::locale()])->setTime($h, 0)->isoFormat('LT'),
            ];
        }

        return ['columns' => $columns, 'hours' => $hours, 'gridStart' => $gridStart, 'gridMinutes' => $total];
    }

    /**
     * @param  list<array<string, mixed>>  $events
     * @return list<array<string, mixed>>
     */
    private function eventsOn(array $events, CarbonImmutable $day): array
    {
        $dayStart = $day->startOfDay();
        $dayEnd = $dayStart->addDay();

        $onDay = array_values(array_filter($events, function (array $e) use ($dayStart, $dayEnd): bool {
            if ($e['allDay']) {
                return $e['start'] < $dayEnd && $e['end'] >= $dayStart;
            }

            return $e['start'] < $dayEnd && ($e['end'] > $dayStart || ($e['end']->equalTo($e['start']) && $e['start'] >= $dayStart));
        }));

        usort($onDay, fn (array $a, array $b): int => [$a['allDay'] ? 0 : 1, $a['start']->getTimestamp(), $a['id']] <=> [$b['allDay'] ? 0 : 1, $b['start']->getTimestamp(), $b['id']]);

        return $onDay;
    }

    /**
     * @return array{0: list<array<string, mixed>>, 1: bool}
     */
    private function eventsBetween(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $column = (string) $this->dateColumn;
        $query = $this->scopedQuery()->reorder();
        $start = $from->startOfDay()->format('Y-m-d H:i:s');
        $end = $to->format('Y-m-d H:i:s');
        // An event with no end value runs for the default duration, so one that began just before the range can reach into it.
        $earliest = $from->startOfDay()->subMinutes($this->defaultDuration)->format('Y-m-d H:i:s');

        $query->where(function (Builder $q) use ($column, $start, $end, $earliest): void {
            $q->whereBetween($column, [$earliest, $end]);

            if ($this->endColumn !== null) {
                $q->orWhere(fn (Builder $inner) => $inner->where($column, '<', $start)->where((string) $this->endColumn, '>=', $start));
            }
        });

        $records = $query->orderBy($column)->orderBy($query->getModel()->getKeyName())->limit(self::MAX_EVENTS + 1)->get();
        $truncated = $records->count() > self::MAX_EVENTS;
        $events = [];

        foreach ($records->take(self::MAX_EVENTS) as $record) {
            $event = $this->normalise($record);

            if ($event !== null) {
                $events[] = $event;
            }
        }

        return [$events, $truncated];
    }

    /** @return array<string, mixed>|null */
    private function normalise(Model $record): ?array
    {
        $column = (string) $this->dateColumn;
        $raw = $record->getAttribute($column);

        if ($raw === null || $raw === '') {
            return null;
        }

        $start = CarbonImmutable::parse($raw);
        $allDay = $this->isAllDay($record, $column);
        $rawEnd = $this->endColumn === null ? null : $record->getAttribute($this->endColumn);
        $end = $rawEnd === null || $rawEnd === '' ? null : CarbonImmutable::parse($rawEnd);

        if ($allDay) {
            $start = $start->startOfDay();
            $end = ($end !== null && $end >= $start ? $end : $start)->endOfDay();
        } else {
            $end = $end !== null && $end >= $start ? $end : $start->addMinutes($this->defaultDuration);
        }

        return [
            'id' => (string) $record->getKey(),
            'title' => $this->text($this->eventTitle, $record) ?? (string) $record->getKey(),
            'color' => $this->colorFor($record),
            'start' => $start,
            'end' => $end,
            'allDay' => $allDay,
            'time' => $allDay ? null : $start->settings(['locale' => LocaleFormatter::locale()])->isoFormat('LT'),
            'range' => $allDay
                ? __('architect::architect.calendar_all_day')
                : $start->settings(['locale' => LocaleFormatter::locale()])->isoFormat('LT').' – '.$end->settings(['locale' => LocaleFormatter::locale()])->isoFormat('LT'),
        ];
    }

    private function isAllDay(Model $record, string $column): bool
    {
        if ($this->allDay !== null) {
            return (bool) ($this->allDay instanceof Closure ? ($this->allDay)($record) : data_get($record, $this->allDay));
        }

        $cast = (string) ($record->getCasts()[$column] ?? '');

        return in_array($cast, ['date', 'immutable_date'], true) || str_starts_with($cast, 'date:') || str_starts_with($cast, 'immutable_date:');
    }

    private function colorFor(Model $record): ?string
    {
        if ($this->eventColor === null) {
            return null;
        }

        $color = $this->text($this->eventColor, $record);

        if ($color === null) {
            return null;
        }

        if (in_array($color, self::COLORS, true) || preg_match('/^#(?:[0-9a-fA-F]{3}|[0-9a-fA-F]{4}|[0-9a-fA-F]{6}|[0-9a-fA-F]{8})$/', $color) === 1) {
            return $color;
        }

        return null;
    }

    /** @param  list<CarbonImmutable>  $days */
    private function titleFor(string $view, CarbonImmutable $focus, array $days): string
    {
        if ($view === 'month') {
            return $focus->translatedFormat('F Y');
        }

        if ($view === 'day') {
            return $focus->translatedFormat('l, F j, Y');
        }

        $first = $days[0];
        $last = $days[6];

        if ($first->year !== $last->year) {
            return $first->translatedFormat('M j, Y').' – '.$last->translatedFormat('M j, Y');
        }

        return $first->month === $last->month
            ? $first->translatedFormat('F j').' – '.$last->translatedFormat('j, Y')
            : $first->translatedFormat('M j').' – '.$last->translatedFormat('M j, Y');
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

    private function text(string|Closure $source, Model $record): ?string
    {
        $value = $source instanceof Closure ? $source($record) : data_get($record, $source);

        return $value === null || $value === '' ? null : (string) $value;
    }

    private function assertComplete(): void
    {
        if ($this->dateColumn === null) {
            throw new LogicException('A calendar needs dateColumn() to say which column holds when each record happens.');
        }

        if (! in_array($this->view, $this->views, true)) {
            throw new LogicException("The calendar opens on the '{$this->view}' view, which is not one of its views (".implode(', ', $this->views).').');
        }
    }

    private static function assertView(string $view): void
    {
        if (! in_array($view, self::VIEWS, true)) {
            throw new InvalidArgumentException('A calendar view must be one of: '.implode(', ', self::VIEWS).". '{$view}' given.");
        }
    }

    private static function assertIdentifier(string $column): void
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column) !== 1) {
            throw new InvalidArgumentException("'{$column}' is not a valid column name.");
        }
    }
}
