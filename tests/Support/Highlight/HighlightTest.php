<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Highlight;

use Entelechy\Architect\Support\Highlight\Ansi;
use Entelechy\Architect\Support\Highlight\Highlighter;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;

class HighlightTest extends TestCase
{
    /**
     * The same cases are run against the JavaScript parser in tests/js/ansi.test.mjs, so the two cannot drift apart.
     *
     * @return iterable<string, array{string, array<int, mixed>}>
     */
    public static function ansiCases(): iterable
    {
        foreach (json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/ansi-cases.json'), true, flags: JSON_THROW_ON_ERROR) as $case) {
            yield $case['name'] => [$case['input'], $case['lines']];
        }
    }

    #[DataProvider('ansiCases')]
    public function test_ansi_matches_the_shared_cases(string $input, array $expected): void
    {
        $this->assertSame($expected, Ansi::parse($input));
    }

    public function test_highlighter_marks_tokens_without_changing_the_text(): void
    {
        $code = "<?php\n// note\n\$a = 'x';\nreturn 1;";
        $lines = Highlighter::tokenize($code, 'php');

        $this->assertSame($code, implode("\n", array_map(static fn (array $line): string => implode('', array_column($line, 'text')), $lines)));
        $classes = array_unique(array_filter(array_merge(...array_map(static fn (array $line): array => array_column($line, 'class'), $lines))));
        foreach (['arch-token--comment', 'arch-token--variable', 'arch-token--string', 'arch-token--keyword', 'arch-token--number'] as $class) {
            $this->assertContains($class, $classes);
        }
    }

    public function test_highlighter_covers_each_language_and_refuses_the_rest(): void
    {
        foreach (['php' => '$a = 1;', 'ts' => 'const a = 1;', 'json' => '{"a": true}', 'bash' => 'echo "$HOME"', 'sql' => 'SELECT 1', 'css' => 'a { color: red; }', 'html' => '<p class="a">x</p>', 'yml' => 'a: 1', 'py' => 'def f(): pass'] as $language => $code) {
            $this->assertNotNull(Highlighter::tokenize($code, $language), $language);
        }
        $this->assertNull(Highlighter::tokenize('x', 'cobol'));
        $this->assertNull(Highlighter::tokenize(str_repeat('a', Highlighter::MAX_LENGTH + 1), 'php'));
    }

    public function test_keywords_after_a_member_access_are_not_keywords(): void
    {
        $line = Highlighter::tokenize('$o->print();', 'php')[0];

        $this->assertNotContains('arch-token--keyword', array_column($line, 'class'));
    }

    public function test_pathological_input_stays_fast(): void
    {
        $start = microtime(true);
        Highlighter::tokenize(str_repeat('"'.str_repeat('\\', 50), 400), 'php');
        Highlighter::tokenize(str_repeat('/* ', 20000), 'js');

        $this->assertLessThan(2.0, microtime(true) - $start);
    }

    public function test_code_block_renders_highlighted_and_ansi_text_escaped(): void
    {
        $html = Blade::render('<x-architect::code-block :code="$code" language="php" />', ['code' => "<?php echo '<b>';"]);
        $this->assertStringContainsString('<span class="arch-token--keyword">echo</span>', $html);
        $this->assertStringContainsString('data-language="php"', $html);
        $this->assertStringNotContainsString('<b>', $html);

        $ansi = Blade::render('<x-architect::code-block :code="$code" :ansi="true" />', ['code' => "\e[31m<script>x</script>\e[0m\e[38;2;1;2;3mT"]);
        $this->assertStringContainsString('<span class="arch-ansi-fg-1">&lt;script&gt;x&lt;/script&gt;</span>', $ansi);
        $this->assertStringContainsString('<span style="color:#010203">T</span>', $ansi);
        $this->assertStringNotContainsString("\e", $ansi);

        $diff = Blade::render('<x-architect::code-block :code="$code" language="json" :diff="true" />', ['code' => "+{\"a\": 1}\n x"]);
        $this->assertStringContainsString('data-diff="add"', $diff);
        $this->assertStringContainsString('arch-token--property', $diff);

        $unknown = Blade::render('<x-architect::code-block code="x" language="cobol" />');
        $this->assertStringNotContainsString('data-language', $unknown);
    }

    public function test_code_block_rejects_bad_language_and_conflicting_options(): void
    {
        foreach (['language="a b"', ':language="[]"', ':ansi="true" language="php"', ':ansi="true" :diff="true"', 'ansi="yes"'] as $attributes) {
            try {
                Blade::render("<x-architect::code-block code=\"x\" {$attributes} />");
                $this->fail("Expected failure: {$attributes}");
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause, $attributes);
            }
        }
    }

    public function test_terminal_interprets_ansi_by_default_and_can_show_it_raw(): void
    {
        $html = Blade::render('<x-architect::terminal command="t" :output="$o" />', ['o' => "\e[32mok\e[0m"]);
        $this->assertStringContainsString('arch-ansi-fg-2', $html);

        $raw = Blade::render('<x-architect::terminal command="t" :output="$o" :ansi="false" />', ['o' => "\e[32mok"]);
        $this->assertStringNotContainsString('arch-ansi-fg-2', $raw);
    }

    public function test_terminal_and_message_stream_urls_are_validated(): void
    {
        $terminal = Blade::render('<x-architect::terminal command="t" stream-url="/stream" :autostart="false" />');
        $this->assertStringContainsString('architectTerminal(', $terminal);
        $this->assertStringContainsString('wire:ignore', $terminal);

        $message = Blade::render('<x-architect::message stream-url="https://example.com/s">Hi</x-architect::message>');
        $this->assertStringContainsString('architectMessageStream(', $message);
        $this->assertStringContainsString('aria-busy="true"', $message);

        foreach (['<x-architect::terminal command="t" stream-url="javascript:alert(1)" />', '<x-architect::terminal command="t" stream-url="mailto:a@b.c" />', '<x-architect::terminal command="t" stream-url="/s" :max-lines="5" />', '<x-architect::message stream-url="data:text/plain,x" />'] as $template) {
            try {
                Blade::render($template);
                $this->fail("Expected failure: {$template}");
            } catch (ViewException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
