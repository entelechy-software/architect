<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Stream;

use Entelechy\Architect\Support\Stream\StreamEmitter;
use Entelechy\Architect\Support\Stream\StreamResponse;
use Entelechy\Architect\Tests\TestCase;
use RuntimeException;

class StreamTest extends TestCase
{
    public function test_events_are_framed_as_json_so_output_cannot_break_the_stream(): void
    {
        $sent = '';
        $emit = new StreamEmitter(function (string $text) use (&$sent): void {
            $sent .= $text;
        }, static fn (): bool => false);

        $emit->chunk("line one\n\nevent: injected\ndata: x");
        $emit->chunk('');
        $emit->status('running');
        $emit->done(exitCode: 2, failed: true);
        $emit->chunk('after the end is ignored');

        $this->assertSame(
            "event: chunk\ndata: {\"text\":\"line one\\n\\nevent: injected\\ndata: x\"}\n\n"
            ."event: status\ndata: {\"status\":\"running\"}\n\n"
            ."event: done\ndata: {\"status\":\"error\",\"exitCode\":2}\n\n",
            $sent
        );
        $this->assertTrue($emit->finished());
    }

    public function test_a_stream_the_producer_does_not_end_is_ended_for_it(): void
    {
        $sent = '';
        $emit = new StreamEmitter(function (string $text) use (&$sent): void {
            $sent .= $text;
        }, static fn (): bool => false);

        StreamResponse::run(static fn (StreamEmitter $e) => $e->chunk('hi'), $emit);

        $this->assertStringEndsWith("event: done\ndata: {\"status\":\"done\"}\n\n", $sent);
    }

    public function test_an_exception_is_reported_and_never_shown_to_the_reader(): void
    {
        $sent = '';
        $emit = new StreamEmitter(function (string $text) use (&$sent): void {
            $sent .= $text;
        }, static fn (): bool => false);

        $this->withoutExceptionHandling();
        try {
            StreamResponse::run(static function (): void {
                throw new RuntimeException('secret database password');
            }, $emit);
        } catch (RuntimeException) {
            $this->fail('The exception must not escape the stream.');
        }

        $this->assertStringContainsString('event: error', $sent);
        $this->assertStringNotContainsString('secret', $sent);
    }

    public function test_the_response_carries_streaming_headers(): void
    {
        $response = StreamResponse::make(static fn (StreamEmitter $emit) => $emit->done());

        $this->assertStringStartsWith('text/event-stream', (string) $response->headers->get('Content-Type'));
        $this->assertSame('no', $response->headers->get('X-Accel-Buffering'));
        $this->assertStringContainsString('no-cache', (string) $response->headers->get('Cache-Control'));
    }

    public function test_an_aborted_connection_does_not_get_a_closing_event(): void
    {
        $sent = '';
        $emit = new StreamEmitter(function (string $text) use (&$sent): void {
            $sent .= $text;
        }, static fn (): bool => true);

        StreamResponse::run(static fn (StreamEmitter $e) => $e->chunk('x'), $emit);

        $this->assertStringNotContainsString('event: done', $sent);
    }
}
