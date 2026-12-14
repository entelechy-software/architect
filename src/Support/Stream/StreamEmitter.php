<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Stream;

use Closure;

/**
 * Writes the events of the terminal/message streaming protocol (see resources/js/components/architectStream.js).
 *
 * Every payload is JSON, so output containing newlines or anything that looks like an SSE field cannot break the framing.
 * Output that is not valid UTF-8 is substituted rather than failing the stream.
 */
final class StreamEmitter
{
    private bool $finished = false;

    /**
     * @param  Closure(string): void  $write  Sends text to the client and flushes it.
     * @param  Closure(): bool  $aborted  Whether the client has gone away.
     */
    public function __construct(private readonly Closure $write, private readonly Closure $aborted) {}

    /** Output to append. */
    public function chunk(string $text): void
    {
        if ($text !== '') {
            $this->send('chunk', ['text' => $text]);
        }
    }

    /** A state change that does not end the stream, e.g. `running`. */
    public function status(string $status): void
    {
        $this->send('status', ['status' => $status]);
    }

    /** The end of a successful (or, with `$failed`, failed) run. */
    public function done(?int $exitCode = null, bool $failed = false): void
    {
        $this->finish('done', array_filter(['status' => $failed ? 'error' : 'done', 'exitCode' => $exitCode], static fn (mixed $v): bool => $v !== null));
    }

    /** The end of a failed run. Do not pass exception messages: the reader sees this text. */
    public function error(string $message = ''): void
    {
        $this->finish('error', $message === '' ? [] : ['message' => mb_substr($message, 0, 300)]);
    }

    /** A comment line that keeps proxies from closing an idle connection. */
    public function heartbeat(): void
    {
        if (! $this->finished) {
            ($this->write)(": ping\n\n");
        }
    }

    public function aborted(): bool
    {
        return ($this->aborted)();
    }

    public function finished(): bool
    {
        return $this->finished;
    }

    /** @param  array<string, mixed>  $payload */
    private function finish(string $event, array $payload): void
    {
        $this->send($event, $payload);
        $this->finished = true;
    }

    /** @param  array<string, mixed>  $payload */
    private function send(string $event, array $payload): void
    {
        if ($this->finished) {
            return;
        }
        ($this->write)("event: {$event}\ndata: ".json_encode((object) $payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n\n");
    }
}
