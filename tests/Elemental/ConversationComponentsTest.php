<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Elemental\SafeUrl;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class ConversationComponentsTest extends TestCase
{
    public function test_safe_url_refuses_scriptable_and_obfuscated_urls(): void
    {
        foreach (['/files/a.pdf', 'https://example.test/a', 'mailto:a@example.test', 'tel:+441234', 'a/b.png'] as $url) {
            $this->assertTrue(SafeUrl::allows($url), $url);
        }
        foreach (['javascript:alert(1)', ' javascript:alert(1)', "java\tscript:alert(1)", 'data:text/html;base64,AAAA', 'vbscript:x', '', 'data:image/png;base64,AAAA'] as $url) {
            $this->assertFalse(SafeUrl::allows($url), $url);
        }
        $this->assertTrue(SafeUrl::allows('data:image/png;base64,AAAA', true));
        $this->assertFalse(SafeUrl::allows('data:image/svg+xml;base64,AAAA', true));
    }

    public function test_code_block_escapes_code_numbers_lines_and_marks_diffs_without_copying_markers(): void
    {
        $html = Blade::render('<x-architect::code-block :code="$code" title="a.php" :line-numbers="true" :start-line="10" :highlight="[11]" :diff="true" />', [
            'code' => "keep\n+<b>added</b>\n-removed\n\nend\n",
        ]);

        $this->assertStringContainsString('&lt;b&gt;added&lt;/b&gt;', $html);
        $this->assertStringNotContainsString('<b>added', $html);
        $this->assertStringContainsString('--arch-code-start: 9', $html);
        $this->assertStringContainsString('data-line-numbers="true"', $html);
        $this->assertSame(5, substr_count($html, 'class="arch-code-block__line"'));
        $this->assertMatchesRegularExpression('/data-diff="add" data-marker="\+"\s+data-highlighted="true"\s*>&lt;b&gt;added/', $html);
        $this->assertMatchesRegularExpression('/data-diff="remove" data-marker="-"\s*>removed</', $html);
        $this->assertStringContainsString('dir="ltr" tabindex="0" role="region" aria-label="a.php"', $html);
        // Page-wide highlighters rewrite pre/code and would destroy the line spans that Copy and numbering depend on.
        $this->assertStringNotContainsString('<pre', $html);
        $this->assertStringNotContainsString('<code', $html);
        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
    }

    public function test_code_block_copy_text_comes_from_the_line_text_so_markers_and_numbers_are_left_out(): void
    {
        $html = Blade::render('<x-architect::code-block :code="$code" />', ['code' => 'one']);

        $this->assertStringContainsString("map((line) => line.textContent).join('\\n')", $html);
        $this->assertStringNotContainsString('data-code', $html);
    }

    public function test_code_block_rejects_invalid_options(): void
    {
        foreach ([
            '<x-architect::code-block :code="1" />',
            '<x-architect::code-block code="x" :start-line="0" />',
            '<x-architect::code-block code="x" :highlight="[0]" />',
            '<x-architect::code-block code="x" title="" />',
            '<x-architect::code-block code="x" copy="yes" />',
        ] as $template) {
            $this->assertInvalid($template);
        }
    }

    public function test_attachment_states_progress_and_link_are_accessible(): void
    {
        $html = Blade::render('<x-architect::attachment name="r.pdf" state="uploading" :progress="64" href="/f" link-label="Open r.pdf"><x-slot:actions><button aria-label="Remove r.pdf">x</button></x-slot:actions></x-architect::attachment>');

        $this->assertStringContainsString('data-state="uploading"', $html);
        $this->assertStringContainsString('aria-busy="true"', $html);
        $this->assertStringContainsString('Uploading · 64%', $html);
        $this->assertStringContainsString('<progress class="arch-attachment__progress" max="100" value="64" aria-label="Upload progress for r.pdf">', $html);
        $this->assertStringContainsString('<a class="arch-attachment__trigger" href="/f" aria-label="Open r.pdf">', $html);
        $this->assertStringContainsString('aria-label="Remove r.pdf"', $html);

        $error = Blade::render('<x-architect::attachment name="r.pdf" state="error" />');
        $this->assertStringContainsString('role="alert"', $error);
        $this->assertStringContainsString('Upload failed', $error);
    }

    public function test_attachment_rejects_unsafe_or_unlabelled_input(): void
    {
        foreach ([
            '<x-architect::attachment name="a" image="javascript:alert(1)" />',
            '<x-architect::attachment name="a" href="javascript:alert(1)" link-label="Open" />',
            '<x-architect::attachment name="a" href="/f" />',
            '<x-architect::attachment name="a" :progress="50" />',
            '<x-architect::attachment name="a" state="uploading" :progress="101" />',
            '<x-architect::attachment name="" />',
        ] as $template) {
            $this->assertInvalid($template);
        }
    }

    public function test_message_marks_its_origin_and_streaming_state_for_the_scroller(): void
    {
        $html = Blade::render('<x-architect::message from="user" label="Greg" time="10:00" :streaming="true">Hello</x-architect::message>');

        $this->assertStringContainsString('<article class="arch-message" data-arch-message data-from="user" aria-label="Greg"', $html);
        $this->assertStringContainsString('aria-busy="true" data-streaming="true"', $html);
        $this->assertStringContainsString('Hello', $html);
        $this->assertStringContainsString('aria-label="Assistant message"', Blade::render('<x-architect::message>x</x-architect::message>'));
        $this->assertInvalid('<x-architect::message from="robot" />');
    }

    public function test_marker_divider_is_a_named_separator_and_note_keeps_its_content_readable(): void
    {
        $divider = Blade::render('<x-architect::marker label="Today" />');
        $this->assertStringContainsString('role="separator"', $divider);
        $this->assertStringContainsString('aria-label="Today"', $divider);

        $note = Blade::render('<x-architect::marker variant="note">Edited</x-architect::marker>');
        $this->assertStringContainsString('role="note"', $note);
        $this->assertStringNotContainsString('role="separator"', $note);
        $this->assertStringNotContainsString('aria-hidden="true">Edited', $note);
        $this->assertInvalid('<x-architect::marker variant="note" />');
    }

    public function test_trace_lines_expand_only_when_they_have_detail_and_name_their_status(): void
    {
        $html = Blade::render('<x-architect::trace label="Steps"><x-architect::trace-line title="Ran tests" status="running" description="2s">Output</x-architect::trace-line><x-architect::trace-line title="Done" /></x-architect::trace>');

        $this->assertStringContainsString('<ol class="arch-trace" aria-label="Steps">', $html);
        $this->assertSame(1, substr_count($html, '<details'));
        $this->assertStringContainsString('aria-busy="true"', $html);
        $this->assertStringContainsString('In progress', $html);
        $this->assertStringContainsString('<span class="arch-sr-only">Done</span>', $html);
        $this->assertInvalid('<x-architect::trace-line title="x" status="stuck" />');
        $this->assertInvalid('<x-architect::trace-line title="x" icon="fa-x&quot; onclick=&quot;y" />');
        $this->assertInvalid('<x-architect::trace />');
    }

    public function test_message_scroller_is_a_labelled_log_with_a_jump_control_and_polite_announcements(): void
    {
        $html = Blade::render('<x-architect::message-scroller label="Chat" start="last-user" height="20rem"><x-architect::message from="user">Hi</x-architect::message></x-architect::message-scroller>');

        $this->assertStringContainsString('role="log" aria-live="off" aria-label="Chat" tabindex="0"', $html);
        $this->assertStringContainsString('x-data="architectMessageScroller(', $html);
        $this->assertStringContainsString('--arch-message-scroller-height: 20rem', $html);
        $this->assertStringContainsString('Jump to latest', $html);
        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
        $this->assertStringContainsString('data-arch-message', $html);

        foreach ([
            '<x-architect::message-scroller label="" />',
            '<x-architect::message-scroller label="Chat" start="top" />',
            '<x-architect::message-scroller label="Chat" height="1;color:red" />',
            '<x-architect::message-scroller label="Chat" :threshold="-1" />',
        ] as $template) {
            $this->assertInvalid($template);
        }
    }

    public function test_item_aspect_ratio_and_scroll_area_validate_and_escape(): void
    {
        $item = Blade::render('<x-architect::item title="Docs <b>" description="Guide" href="/docs" variant="outline"><x-slot:actions><button>Go</button></x-slot:actions></x-architect::item>');
        $this->assertStringContainsString('<a class="arch-item__link" href="/docs">Docs &lt;b&gt;</a>', $item);
        $this->assertStringContainsString('arch-item__actions', $item);
        $this->assertInvalid('<x-architect::item title="x" href="javascript:alert(1)" />');
        $this->assertInvalid('<x-architect::item title="x" variant="loud" />');

        $this->assertStringContainsString('--arch-aspect-ratio: 4 / 3', Blade::render('<x-architect::aspect-ratio ratio="4:3">x</x-architect::aspect-ratio>'));
        $this->assertStringContainsString('--arch-aspect-ratio: 1.5', Blade::render('<x-architect::aspect-ratio :ratio="1.5">x</x-architect::aspect-ratio>'));
        $this->assertInvalid('<x-architect::aspect-ratio ratio="0/9" />');
        $this->assertInvalid('<x-architect::aspect-ratio ratio="wide" />');

        $area = Blade::render('<x-architect::scroll-area label="Log" height="10rem" orientation="both">x</x-architect::scroll-area>');
        $this->assertStringContainsString('role="region" tabindex="0" aria-label="Log"', $area);
        $this->assertStringContainsString('--arch-scroll-area-height: 10rem', $area);
        $this->assertInvalid('<x-architect::scroll-area label="Log" height="10rem;color:red" />');
        $this->assertInvalid('<x-architect::scroll-area label="" />');
    }

    public function test_the_components_are_discoverable(): void
    {
        $tags = array_column((new ComponentCatalogue)->blade(), 'tag');

        foreach (['aspect-ratio', 'attachment', 'code-block', 'item', 'marker', 'message', 'message-scroller', 'scroll-area', 'trace', 'trace-line'] as $name) {
            $this->assertContains("<x-architect::{$name}>", $tags);
        }
    }

    private function assertInvalid(string $template): void
    {
        try {
            Blade::render($template);
            $this->fail("Expected an invalid component to fail: {$template}");
        } catch (ViewException $exception) {
            $cause = $exception;
            while ($cause->getPrevious() !== null) {
                $cause = $cause->getPrevious();
            }
            $this->assertInstanceOf(InvalidArgumentException::class, $cause, $template);
        }
    }
}
