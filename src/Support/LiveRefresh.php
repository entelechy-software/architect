<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support;

use InvalidArgumentException;

/**
 * How a component keeps itself fresh: re-reading its data every N seconds, but only while the page is visible and online,
 * backing off when requests fail, and showing "Updated 12s ago" with a pause button.
 *
 * A value object shared by every builder that has `liveRefresh()`. The behaviour itself is the architectLiveRefresh
 * Alpine component; see the Live Refresh docs page.
 */
final class LiveRefresh
{
    public const MAX_SECONDS = 86400;

    private function __construct(
        public readonly int $seconds,
        public readonly bool $pauseWhenHidden,
        public readonly bool $indicator,
        public readonly ?string $fingerprintOn,
    ) {}

    /**
     * @param  int  $seconds  Seconds between refreshes (at least `architect.live_refresh.min_seconds`, 5 by default).
     * @param  bool  $pauseWhenHidden  Stop asking while the browser tab is hidden, and catch up when it is shown again.
     * @param  bool  $indicator  Show the "Updated just now" text and the pause button.
     * @param  string|null  $fingerprintOn  Tables only: skip the redraw when this column's fingerprint has not changed.
     */
    public static function make(int $seconds, bool $pauseWhenHidden = true, bool $indicator = true, ?string $fingerprintOn = null): self
    {
        $min = max(1, (int) config('architect.live_refresh.min_seconds', 5));

        if ($seconds < $min) {
            throw new InvalidArgumentException("liveRefresh needs at least {$min} seconds between refreshes, {$seconds} given.");
        }

        if ($seconds > self::MAX_SECONDS) {
            throw new InvalidArgumentException('liveRefresh cannot wait more than '.self::MAX_SECONDS." seconds, {$seconds} given.");
        }

        if ($fingerprintOn !== null && trim($fingerprintOn) === '') {
            throw new InvalidArgumentException('liveRefresh fingerprintOn must be a non-empty string when provided.');
        }

        return new self($seconds, $pauseWhenHidden, $indicator, $fingerprintOn === null ? null : trim($fingerprintOn));
    }

    /** @param  array{seconds: int, pauseWhenHidden?: bool, indicator?: bool, fingerprintOn?: ?string}  $data */
    public static function fromArray(array $data): self
    {
        return self::make($data['seconds'], $data['pauseWhenHidden'] ?? true, $data['indicator'] ?? true, $data['fingerprintOn'] ?? null);
    }

    /** @return array{seconds: int, pauseWhenHidden: bool, indicator: bool, fingerprintOn: ?string} */
    public function toArray(): array
    {
        return [
            'seconds' => $this->seconds,
            'pauseWhenHidden' => $this->pauseWhenHidden,
            'indicator' => $this->indicator,
            'fingerprintOn' => $this->fingerprintOn,
        ];
    }
}
