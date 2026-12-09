<?php

declare(strict_types=1);

namespace Entelechy\Architect\Forms\Fields\Concerns;

use Entelechy\Architect\Forms\Validation\ClockTime;
use InvalidArgumentException;

trait HasClockOptions
{
    private bool $withSeconds = false;

    private int $timeStep = 60;

    private string $clockDisplay = 'native';

    private ?string $minTime = null;

    private ?string $maxTime = null;

    /** @var list<string> */
    private array $disabledTimes = [];

    public function seconds(bool $enabled = true): static
    {
        $clone = clone $this;
        $clone->withSeconds = $enabled;

        return $clone;
    }

    public function interval(int $seconds): static
    {
        $clone = clone $this;
        $clone->timeStep = $seconds;

        return $clone;
    }

    public function displayFormat(string $format): static
    {
        if (! in_array($format, ['native', '12h', '24h'], true)) {
            throw new InvalidArgumentException('Clock display format must be native, 12h or 24h.');
        }

        $clone = clone $this;
        $clone->clockDisplay = $format;

        return $clone;
    }

    public function getDisplayFormat(): string
    {
        return $this->clockDisplay;
    }

    public function hasSeconds(): bool
    {
        return $this->withSeconds;
    }

    public function bounds(?string $min, ?string $max): static
    {
        $clone = clone $this;
        $clone->minTime = $min;
        $clone->maxTime = $max;

        return $clone;
    }

    /** @param list<string> $times */
    public function disabledTimes(array $times): static
    {
        $clone = clone $this;
        $clone->disabledTimes = $times;

        return $clone;
    }

    public function getTimeStep(): int
    {
        $this->clockRule();

        return $this->timeStep;
    }

    public function getMinTime(): ?string
    {
        return $this->minTime;
    }

    public function getMaxTime(): ?string
    {
        return $this->maxTime;
    }

    protected function clockRule(bool $range = false, bool $overnight = false): ClockTime
    {
        return new ClockTime($this->withSeconds, $this->timeStep, $this->minTime, $this->maxTime, $this->disabledTimes, $range, $overnight, $this->isRequired());
    }
}
