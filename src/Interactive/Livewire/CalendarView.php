<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Livewire;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Interactive\Calendar\CalendarBuilder;
use Entelechy\Architect\Interactive\Support\DispatchesToasts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The live half of Architect::calendar(): draws the month, week or day, moves between periods, and runs the server
 * callbacks when an event or a date is chosen.
 *
 * Not used directly; `{{ Architect::calendar(...) }}` mounts it with the encrypted definition.
 *
 * Registration: 'architect-calendar'
 */
class CalendarView extends Component
{
    use DispatchesToasts;

    #[Locked]
    public string $payload = '';

    public string $view = 'month';

    /** The day the calendar is centred on, as Y-m-d. */
    public string $date = '';

    /** @var array<int, mixed> Keys of the layers the user has hidden; it comes from the browser, so it is re-validated on use. */
    public array $hiddenLayers = [];

    public function mount(string $payload): void
    {
        $this->payload = $payload;
        $calendar = $this->calendar();
        $this->view = $calendar->getView();
        $this->date = ($this->parseDate($calendar->getDate() ?? '') ?? $calendar->today())->toDateString();
        $this->hiddenLayers = $calendar->defaultHiddenLayers();
    }

    public function next(): void
    {
        $this->date = $this->calendar()->shift($this->currentView(), $this->focus(), 1)->toDateString();
    }

    public function previous(): void
    {
        $this->date = $this->calendar()->shift($this->currentView(), $this->focus(), -1)->toDateString();
    }

    public function today(): void
    {
        $this->date = $this->calendar()->today()->toDateString();
    }

    /**
     * Re-reads the events: a host dispatches `architect:calendar:refresh` after it saved or deleted one (optionally with the
     * calendar's `name`, so other calendars on the page are left alone).
     */
    #[On('architect:calendar:refresh')]
    public function refreshEvents(?string $name = null): void
    {
        if ($name !== null && $name !== $this->calendar()->getName()) {
            $this->skipRender();
        }
    }

    /** Shows or hides one layer; keys that are not layers of this calendar are ignored. */
    public function toggleLayer(string $key): void
    {
        if (! in_array($key, $this->layerKeys(), true)) {
            return;
        }

        $hidden = $this->currentHidden();
        $this->hiddenLayers = in_array($key, $hidden, true)
            ? array_values(array_diff($hidden, [$key]))
            : [...$hidden, $key];

        $this->dispatch('architect:calendar:layers', hidden: $this->hiddenLayers, name: $this->calendar()->getName());
    }

    /**
     * Replaces the hidden layers, such as when restoring what the browser remembered. Unknown keys are dropped.
     *
     * @param  array<int, mixed>  $keys
     */
    public function setHiddenLayers(array $keys): void
    {
        $known = $this->layerKeys();
        $this->hiddenLayers = array_values(array_filter(array_unique(array_map('strval', $keys)), fn (string $key): bool => in_array($key, $known, true)));
    }

    public function setView(string $view): void
    {
        if (in_array($view, $this->calendar()->getViews(), true)) {
            $this->view = $view;
        }
    }

    /** Moves to a date, and optionally a view. Anything that is not a real date or one of the calendar's views is ignored. */
    public function goTo(string $date, ?string $view = null): void
    {
        $target = $this->parseDate($date);

        if ($target !== null) {
            $this->date = $target->toDateString();
        }

        if ($view !== null) {
            $this->setView($view);
        }
    }

    /** @return bool False when the event is not in scope (or no longer exists), or the callback refused. */
    public function selectEvent(int|string $id): bool
    {
        $calendar = $this->calendar();
        $result = null;

        try {
            $found = $calendar->selectEvent($id, $result, $this->currentView(), $this->focus(), $this->currentHidden());
        } catch (AuthorizationException) {
            $this->dispatch('architect:unauthorized');
            $this->toast(__('architect::architect.interactive_open_forbidden'), 'error');

            return false;
        } catch (ValidationException $e) {
            $this->toast((string) (collect($e->errors())->flatten()->first() ?? __('architect::architect.interactive_open_failed')), 'error');

            return false;
        }

        if (! $found) {
            $this->toast(__('architect::architect.calendar_event_unavailable'), 'warning');

            return false;
        }

        $this->dispatch('architect:calendar:event', id: (string) $id, name: $calendar->getName());

        if ($result instanceof RedirectResponse) {
            $this->redirect($result->getTargetUrl());
        }

        return true;
    }

    /**
     * An empty part of a day was chosen. $when is `Y-m-d`, or `Y-m-d\TH:i` for a slot in the week and day views.
     * Runs onDateClick() if there is one; otherwise opens that day.
     */
    public function selectDate(string $when): void
    {
        $calendar = $this->calendar();
        $at = $this->parseDate($when, withTime: true);

        if ($at === null) {
            return;
        }

        if (! $calendar->hasDateHandler()) {
            // With a double-click handler, a single click only selects, so the double-click is not preceded by a navigation.
            if (! $calendar->hasDateDoubleHandler()) {
                $this->goTo($at->toDateString(), 'day');
            }

            return;
        }

        $result = null;

        try {
            $calendar->selectDate($at, $result);
        } catch (AuthorizationException) {
            $this->dispatch('architect:unauthorized');
            $this->toast(__('architect::architect.interactive_action_forbidden'), 'error');

            return;
        } catch (ValidationException $e) {
            $this->toast((string) (collect($e->errors())->flatten()->first() ?? __('architect::architect.interactive_action_failed')), 'error');

            return;
        }

        $this->dispatch('architect:calendar:date', date: $at->format(str_contains($when, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d'), name: $calendar->getName());

        if ($result instanceof RedirectResponse) {
            $this->redirect($result->getTargetUrl());
        }
    }

    /** An empty part of a day was double-clicked. $when is `Y-m-d`, or `Y-m-d\TH:i` for a slot in the week and day views. */
    public function selectDateDouble(string $when): void
    {
        $calendar = $this->calendar();
        $at = $this->parseDate($when, withTime: true);

        if ($at === null || ! $calendar->hasDateDoubleHandler()) {
            return;
        }

        $result = null;

        try {
            $calendar->selectDateDouble($at, $result);
        } catch (AuthorizationException) {
            $this->dispatch('architect:unauthorized');
            $this->toast(__('architect::architect.interactive_action_forbidden'), 'error');

            return;
        } catch (ValidationException $e) {
            $this->toast((string) (collect($e->errors())->flatten()->first() ?? __('architect::architect.interactive_action_failed')), 'error');

            return;
        }

        $this->dispatch('architect:calendar:date-double', date: $at->format(str_contains($when, 'T') ? 'Y-m-d\TH:i' : 'Y-m-d'), name: $calendar->getName());

        if ($result instanceof RedirectResponse) {
            $this->redirect($result->getTargetUrl());
        }
    }

    public function render(): View
    {
        $calendar = $this->calendar();
        $view = $this->currentView();

        return view('architect::interactive.calendar', [
            'calendar' => $calendar,
            'layout' => $calendar->layout($view, $this->focus(), $this->currentHidden()),
            'views' => $calendar->getViews(),
            'hasDateHandler' => $calendar->hasDateHandler(),
            'hasDateDoubleHandler' => $calendar->hasDateDoubleHandler(),
            'weekStartsOn' => $calendar->getWeekStartsOn(),
        ]);
    }

    private function calendar(): CalendarBuilder
    {
        return CalendarBuilder::fromPayload($this->payload);
    }

    /** The view to draw: a client-set value is only honoured if it is one of the calendar's views. */
    private function currentView(): string
    {
        $views = $this->calendar()->getViews();

        return in_array($this->view, $views, true) ? $this->view : $views[0];
    }

    private function focus(): CarbonImmutable
    {
        return $this->parseDate($this->date) ?? $this->calendar()->today();
    }

    /** @return list<string> */
    private function layerKeys(): array
    {
        return array_map(fn (array $layer): string => $layer['key'], $this->calendar()->resolveLayers());
    }

    /**
     * The hidden layers, limited to real ones (the property comes from the browser).
     *
     * @return list<string>
     */
    private function currentHidden(): array
    {
        $known = $this->layerKeys();

        return array_values(array_filter(array_map('strval', $this->hiddenLayers), fn (string $key): bool => in_array($key, $known, true)));
    }

    private function parseDate(string $value, bool $withTime = false): ?CarbonImmutable
    {
        $formats = $withTime ? ['!Y-m-d\TH:i', '!Y-m-d'] : ['!Y-m-d'];

        foreach ($formats as $format) {
            try {
                $date = CarbonImmutable::createFromFormat($format, $value);
            } catch (\Throwable) {
                continue;
            }

            if ($date !== null && $date->format(ltrim($format, '!')) === $value && $date->year >= 1900 && $date->year <= 2200) {
                return $date;
            }
        }

        return null;
    }
}
