<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Calendar;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * One occurrence on a calendar that is fed by `Architect::calendar()->events(...)` instead of an Eloquent model.
 *
 * Times are wall-clock times in the calendar's own timezone; the calendar does not convert them.
 */
final class CalendarEvent
{
    public readonly string $id;

    public readonly CarbonImmutable $start;

    public readonly ?CarbonImmutable $end;

    /**
     * @param  string|int  $id  Stable within the visible range; identifies the occurrence when it is chosen.
     * @param  string|null  $layer  The key of the layer the event belongs to, so it can be shown or hidden with it.
     * @param  string|null  $color  primary, success, warning, danger, info, gray or a hex colour. Defaults to the layer's colour.
     * @param  string|null  $icon  A Font Awesome name such as `wallet`, or full classes such as `fa-regular fa-star`. Defaults to the layer's icon.
     */
    public function __construct(
        string|int $id,
        public readonly string $title,
        DateTimeInterface|string $start,
        DateTimeInterface|string|null $end = null,
        public readonly bool $allDay = false,
        public readonly ?string $layer = null,
        public readonly ?string $color = null,
        public readonly ?string $icon = null,
    ) {
        $this->id = (string) $id;
        $this->start = CarbonImmutable::parse($start);
        $this->end = $end === null ? null : CarbonImmutable::parse($end);
    }

    /**
     * @param  array<string, mixed>  $data  `id`, `title`, `start` and optionally `end`, `all_day`, `layer`, `color`, `icon`.
     */
    public static function fromArray(array $data): self
    {
        foreach (['id', 'title', 'start'] as $required) {
            if (! array_key_exists($required, $data) || $data[$required] === null || $data[$required] === '') {
                throw new InvalidArgumentException("A calendar event array needs '{$required}'.");
            }
        }

        return new self(
            $data['id'],
            (string) $data['title'],
            $data['start'],
            $data['end'] ?? null,
            (bool) ($data['all_day'] ?? $data['allDay'] ?? false),
            isset($data['layer']) ? (string) $data['layer'] : null,
            isset($data['color']) ? (string) $data['color'] : null,
            isset($data['icon']) ? (string) $data['icon'] : null,
        );
    }
}
