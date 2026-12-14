<?php

declare(strict_types=1);

namespace Entelechy\Architect\Support\Stream;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * A Server-Sent Events response for <x-architect::terminal stream-url> and <x-architect::message stream-url>.
 *
 *     Route::get('/deploy/stream', fn () => StreamResponse::make(function (StreamEmitter $emit) {
 *         foreach (run() as $line) {
 *             if ($emit->aborted()) return;
 *             $emit->chunk($line."\n");
 *         }
 *         $emit->done(exitCode: 0);
 *     }));
 *
 * This only sends events. Authorise the route like any other: the reader's browser is not a permission check, and the output
 * is whatever the callback writes, so it must not contain anything the reader may not see. If the callback throws, the
 * exception is reported and the reader sees a generic failure, never the exception message.
 */
final class StreamResponse
{
    /**
     * @param  Closure(StreamEmitter): void  $producer
     * @param  array<string, string>  $headers
     * @param  int|null  $timeLimit  Seconds PHP may spend on the stream (0 for no limit); null leaves max_execution_time alone.
     */
    public static function make(Closure $producer, array $headers = [], ?int $timeLimit = null): StreamedResponse
    {
        return new StreamedResponse(function () use ($producer, $timeLimit): void {
            if ($timeLimit !== null) {
                set_time_limit($timeLimit);
            }
            $emitter = new StreamEmitter(
                static function (string $text): void {
                    echo $text;
                    if (ob_get_level() > 0) {
                        ob_flush();
                    }
                    flush();
                },
                static fn (): bool => connection_aborted() === 1,
            );

            self::run($producer, $emitter);
        }, 200, $headers + [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-transform',
            // Stops nginx from buffering the stream until it ends.
            'X-Accel-Buffering' => 'no',
        ]);
    }

    /** Runs a producer against an emitter, ending the stream if the producer does not. */
    public static function run(Closure $producer, StreamEmitter $emitter): void
    {
        try {
            $producer($emitter);
        } catch (Throwable $exception) {
            report($exception);
            $emitter->error(__('architect::architect.stream_failed'));
        }
        if (! $emitter->finished() && ! $emitter->aborted()) {
            $emitter->done();
        }
    }
}
