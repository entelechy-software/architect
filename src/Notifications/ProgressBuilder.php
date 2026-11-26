<?php

declare(strict_types=1);

namespace Entelechy\Architect\Notifications;

use Entelechy\Architect\Notifications\Models\ArchitectNotification;
use Entelechy\Architect\Notifications\Models\ArchitectProgress;
use InvalidArgumentException;

/**
 * Reports the status of a long-running job (an import, an export, any queued work) to the person who started it.
 *
 * The job writes its state to the database; <livewire:architect-progress-notifications /> polls it and shows a live
 * bar. Nothing needs a websocket or a broadcast channel.
 *
 *   // inside a queued job
 *   Architect::progress('export-'.$export->id)->for($export->user)->label('Exporting members…')
 *       ->update(340, 1200)->send();
 *   Architect::progress('export-'.$export->id)->for($export->user)->complete('Export ready')->url($url, 'Download')->send();
 *
 * Every chain is independent and immutable; send() writes the row for (recipient, key), creating it the first time.
 * Updates while the job is running are throttled (architect.progress.throttle_ms) so a tight loop does not hit the
 * database for every row; completing or failing always writes.
 */
final class ProgressBuilder
{
    /** @var array<string, float> microtime of the last write per recipient and key, in this process */
    private static array $lastWrite = [];

    private mixed $recipient = null;

    private ?string $label = null;

    private ?int $current = null;

    private ?int $total = null;

    private bool $indeterminate = false;

    private ?string $message = null;

    private ?string $url = null;

    private ?string $urlLabel = null;

    private string $status = ArchitectProgress::RUNNING;

    private bool $notifyWhenDone = false;

    private ?int $throttleMs = null;

    private function __construct(private readonly string $key) {}

    public static function make(string $key): self
    {
        if ($key === '' || strlen($key) > 191) {
            throw new InvalidArgumentException('A progress key must be between 1 and 191 characters.');
        }

        return new self($key);
    }

    /** Forget the in-process throttle (tests, or a long-lived worker that handles many jobs). */
    public static function resetThrottle(): void
    {
        self::$lastWrite = [];
    }

    /**
     * Who sees it: a user model or id. Defaults to the signed-in user, which a queued job does not have, so pass it there.
     */
    public function for(mixed $recipient): self
    {
        $clone = clone $this;
        $clone->recipient = $recipient;

        return $clone;
    }

    public function label(string $label): self
    {
        $clone = clone $this;
        $clone->label = $label;

        return $clone;
    }

    /** What is happening right now ("Chunk 3 of 12"), shown under the label. */
    public function message(string $message): self
    {
        $clone = clone $this;
        $clone->message = $message;

        return $clone;
    }

    /** How far along it is. $total is kept from earlier updates when omitted; the amount done never exceeds it. */
    public function update(int $current, ?int $total = null): self
    {
        $clone = clone $this;
        $clone->current = max(0, $current);

        if ($total !== null) {
            $clone->total = max(0, $total);
            $clone->indeterminate = false;
        }

        return $clone;
    }

    /** The amount of work is not known (yet): show a moving bar instead of a percentage. */
    public function indeterminate(): self
    {
        $clone = clone $this;
        $clone->indeterminate = true;
        $clone->total = null;

        return $clone;
    }

    /** A link shown when the job has finished, such as the download. */
    public function url(string $url, ?string $label = null): self
    {
        $clone = clone $this;
        $clone->url = $url;
        $clone->urlLabel = $label;

        return $clone;
    }

    /** Mark it finished successfully. The bar fills, and any `url()` is shown. */
    public function complete(?string $message = null): self
    {
        $clone = clone $this;
        $clone->status = ArchitectProgress::COMPLETED;
        $clone->message = $message ?? $this->message;

        return $clone;
    }

    /** Mark it failed. It stays visible until the person dismisses it. */
    public function fail(string $message): self
    {
        $clone = clone $this;
        $clone->status = ArchitectProgress::FAILED;
        $clone->message = $message;

        return $clone;
    }

    /** Also add an inbox notification (Notification Centre) when it completes or fails. */
    public function notifyWhenDone(bool $notify = true): self
    {
        $clone = clone $this;
        $clone->notifyWhenDone = $notify;

        return $clone;
    }

    /** Minimum milliseconds between writes of running updates from this process; 0 writes every time. */
    public function throttle(int $milliseconds): self
    {
        $clone = clone $this;
        $clone->throttleMs = max(0, $milliseconds);

        return $clone;
    }

    /** Write it. Returns the saved row, or null when disabled or throttled away. */
    public function send(): ?ArchitectProgress
    {
        if (! config('architect.progress.enabled', true)) {
            return null;
        }

        $recipientId = $this->recipientId();
        $running = $this->status === ArchitectProgress::RUNNING;
        $slot = $recipientId.'|'.$this->key;

        if ($running && $this->throttled($slot)) {
            return null;
        }

        $progress = ArchitectProgress::query()->where('recipient_id', $recipientId)->where('key', $this->key)->first()
            ?? new ArchitectProgress(['recipient_id' => $recipientId, 'key' => $this->key, 'current' => 0]);

        $wasFinished = $progress->exists && ! $progress->isRunning();

        $this->apply($progress, $wasFinished);
        $progress->save();

        if ($running) {
            self::$lastWrite[$slot] = microtime(true);
        } else {
            unset(self::$lastWrite[$slot]);
            $this->notifyDone($progress, $recipientId);
        }

        return $progress;
    }

    private function apply(ArchitectProgress $progress, bool $wasFinished): void
    {
        if ($this->label !== null) {
            $progress->label = $this->label;
        }

        if ($this->message !== null) {
            $progress->message = $this->message;
        } elseif ($this->status === ArchitectProgress::RUNNING && $wasFinished) {
            $progress->message = null;
        }

        if ($this->url !== null) {
            $progress->action_url = $this->url;
            $progress->action_label = $this->urlLabel;
        }

        if ($this->indeterminate) {
            $progress->total = null;
        } elseif ($this->total !== null) {
            $progress->total = $this->total;
        }

        if ($this->current !== null) {
            $progress->current = $progress->total !== null ? min($this->current, $progress->total) : $this->current;
        } elseif ($wasFinished && $this->status === ArchitectProgress::RUNNING) {
            $progress->current = 0;
        }

        $progress->status = $this->status;

        if ($this->status === ArchitectProgress::RUNNING) {
            // A new run of a finished key shows again; updates to a run the person dismissed stay dismissed.
            if ($wasFinished) {
                $progress->finished_at = null;
                $progress->dismissed_at = null;
            }

            return;
        }

        $progress->finished_at = now();

        if ($this->status === ArchitectProgress::COMPLETED && $progress->total !== null) {
            $progress->current = $progress->total;
        }

        if ($this->status === ArchitectProgress::FAILED) {
            $progress->dismissed_at = null;
        }
    }

    private function throttled(string $slot): bool
    {
        $window = ($this->throttleMs ?? (int) config('architect.progress.throttle_ms', 500)) / 1000;

        return $window > 0 && isset(self::$lastWrite[$slot]) && (microtime(true) - self::$lastWrite[$slot]) < $window;
    }

    private function recipientId(): int
    {
        $recipient = $this->recipient ?? auth()->id();

        $id = match (true) {
            is_object($recipient) && method_exists($recipient, 'getKey') => $recipient->getKey(),
            is_int($recipient), is_string($recipient) && ctype_digit($recipient) => (int) $recipient,
            default => null,
        };

        if (! is_int($id) && ! (is_string($id) && ctype_digit($id))) {
            throw new InvalidArgumentException("Progress '{$this->key}' has no recipient. Pass one with ->for(\$user): a queued job has no signed-in user.");
        }

        return (int) $id;
    }

    private function notifyDone(ArchitectProgress $progress, int $recipientId): void
    {
        if (! $this->notifyWhenDone) {
            return;
        }

        $failed = $progress->isFailed();

        ArchitectNotification::create([
            'recipient_id' => $recipientId,
            'type' => $failed ? 'progress.failed' : 'progress.completed',
            'data' => [
                'message' => trim(($progress->label ?? $this->key).($progress->message !== null ? ': '.$progress->message : ($failed ? ' failed' : ' finished'))),
                'severity' => $failed ? 'danger' : 'success',
                'progress_key' => $this->key,
            ],
            'action_url' => $progress->action_url,
        ]);
    }
}
