<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Support\ChartDataTable;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class AgentPatternsTest extends TestCase
{
    public function test_confirmation_is_pending_until_the_host_renders_a_new_state(): void
    {
        $pending = Blade::render('<x-architect::confirmation name="deploy" title="Run it?" description="Pushes live." />');
        $this->assertStringContainsString("architect:confirmation:respond', { name: 'deploy', approved: true }", $pending);
        $this->assertStringContainsString('>Approve<', $pending);

        $done = Blade::render('<x-architect::confirmation name="deploy" title="Run it?" state="denied" />');
        $this->assertStringNotContainsString('<button', $done);
        $this->assertStringContainsString('role="status"', $done);
        $this->assertStringContainsString('Denied', $done);
    }

    public function test_reasoning_sources_and_tool_calls(): void
    {
        $this->assertStringContainsString('Thinking…', Blade::render('<x-architect::reasoning :streaming="true">x</x-architect::reasoning>'));
        $this->assertMatchesRegularExpression('/<details[^>]* open/', Blade::render('<x-architect::reasoning :streaming="true">x</x-architect::reasoning>'));
        $done = Blade::render('<x-architect::reasoning :duration="4">x</x-architect::reasoning>');
        $this->assertStringContainsString('Thought for 4 seconds', $done);
        $this->assertDoesNotMatchRegularExpression('/<details[^>]* open/', $done);

        $sources = Blade::render('<x-architect::sources :items="[[\'title\' => \'A\', \'url\' => \'https://example.test/a\'], [\'title\' => \'B\', \'url\' => \'/b\']]" />');
        $this->assertStringContainsString('Used 2 sources', $sources);
        $this->assertStringContainsString('rel="noopener noreferrer"', $sources);

        $tool = Blade::render('<x-architect::tool name="run_tests" status="error" :input="[\'filter\' => \'X\']" output="1 failed" duration="2s" />');
        $this->assertMatchesRegularExpression('/<details[^>]* data-status="error"[^>]* open/', $tool);
        $this->assertStringContainsString('&quot;filter&quot;: &quot;X&quot;', $tool);
        $this->assertStringContainsString('Failed', $tool);
    }

    public function test_terminal_test_results_and_stack_trace_escape_and_summarise(): void
    {
        $terminal = Blade::render('<x-architect::terminal command="npm test" output="<b>x</b>" status="error" :exit-code="1" />');
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $terminal);
        $this->assertStringContainsString('Failed (1)', $terminal);

        $tests = Blade::render('<x-architect::test-results duration="1s" :suites="[[\'name\' => \'S\', \'tests\' => [[\'name\' => \'a\', \'status\' => \'pass\'], [\'name\' => \'b\', \'status\' => \'fail\', \'message\' => \'<x>\'], [\'name\' => \'c\', \'status\' => \'skip\']]]]" />');
        $this->assertStringContainsString('Tests failed', $tests);
        $this->assertStringContainsString('1 passed', $tests);
        $this->assertStringContainsString('1 failed', $tests);
        $this->assertStringContainsString('1 skipped', $tests);
        $this->assertStringContainsString('&lt;x&gt;', $tests);
        $this->assertMatchesRegularExpression('/<details class="arch-test-results__suite"\s+open/', $tests);

        $trace = Blade::render('<x-architect::stack-trace type="TypeError" message="Boom" :frames="[[\'function\' => \'a\', \'file\' => \'a.ts\', \'line\' => 1], [\'function\' => \'b\', \'internal\' => true], [\'function\' => \'c\', \'internal\' => true]]" />');
        $this->assertStringContainsString('2 internal frames', $trace);
        $this->assertStringContainsString('a.ts:1', $trace);
    }

    public function test_checkpoint_context_file_tree_citation_and_prompt_input(): void
    {
        $checkpoint = Blade::render('<x-architect::checkpoint name="cp1" label="Before" />');
        $this->assertStringContainsString("architect:checkpoint:restore', { name: 'cp1' }", $checkpoint);
        $this->assertStringContainsString('Restore: Before', $checkpoint);
        $this->assertStringContainsString('>Current<', Blade::render('<x-architect::checkpoint name="cp1" label="Before" :current="true" />'));

        // A checkpoint holds a Restore button, so it is a group (a separator cannot contain interactive children).
        $this->assertStringContainsString('role="group"', Blade::render('<x-architect::checkpoint name="cp2" label="Before" />'));
        $this->assertStringNotContainsString('role="separator"', Blade::render('<x-architect::checkpoint name="cp3" label="Before" />'));

        $meter = Blade::render('<x-architect::context-usage label="Window" :used="104000" :limit="128000" unit="tokens" />');
        $this->assertStringContainsString('<meter', $meter);
        $this->assertStringContainsString('104,000 / 128,000 tokens', $meter);
        $this->assertStringContainsString('data-level="medium"', $meter);
        $this->assertStringContainsString('data-level="high"', Blade::render('<x-architect::context-usage label="Window" :used="120000" :limit="128000" />'));

        $tree = Blade::render('<x-architect::file-tree label="Changed" :items="[[\'name\' => \'src\', \'children\' => [[\'name\' => \'a.ts\', \'status\' => \'modified\']]]]" />');
        $this->assertStringContainsString('>Modified<', $tree);
        $this->assertMatchesRegularExpression('/<details class="arch-file-tree__folder"\s+open\s*>/', $tree);

        $citation = Blade::render('<x-architect::inline-citation name="c1" :index="1" title="Docs" url="https://example.test" />');
        $this->assertStringContainsString('aria-label="Source 1: Docs"', $citation);
        $this->assertStringContainsString('arch-popover', $citation);

        $prompt = Blade::render('<x-architect::prompt-input name="chat" label="Message" />');
        $this->assertStringContainsString('x-on:keydown.enter', $prompt);
        $this->assertStringContainsString('requestSubmit', $prompt);
        $this->assertStringContainsString('architect:prompt:submit', $prompt);
        $this->assertStringContainsString('>Send<', $prompt);
        $this->assertStringContainsString('>Stop<', Blade::render('<x-architect::prompt-input name="chat" label="Message" :busy="true" />'));
    }

    public function test_invalid_input_is_refused(): void
    {
        foreach ([
            '<x-architect::confirmation name="a b" title="T" />',
            '<x-architect::confirmation name="a" title="T" state="maybe" />',
            '<x-architect::sources :items="[[\'title\' => \'A\', \'url\' => \'javascript:alert(1)\']]" />',
            '<x-architect::inline-citation name="a" :index="0" title="T" url="/x" />',
            '<x-architect::tool name="" />',
            '<x-architect::terminal command="" />',
            '<x-architect::test-results :suites="[[\'name\' => \'S\', \'tests\' => [[\'name\' => \'a\', \'status\' => \'maybe\']]]]" />',
            '<x-architect::stack-trace message="" :frames="[]" />',
            '<x-architect::file-tree label="L" :items="[[\'name\' => \'a\', \'status\' => \'weird\']]" />',
            '<x-architect::context-usage label="L" :used="-1" :limit="10" />',
            '<x-architect::suggestion-list label="L" name="a" :items="[]" />',
            '<x-architect::prompt-input name="a" label="L" :rows="0" />',
            '<x-architect::checkpoint name="a" label="" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail("Expected failure: {$template}");
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause, $template);
            }
        }
    }

    public function test_chart_data_tables_cover_the_chart_shapes(): void
    {
        $this->assertSame([['A', '3'], ['B', '5']], ChartDataTable::from(['labels' => ['A', 'B'], 'series' => [3, 5]])['rows']);
        $categorical = ChartDataTable::from(['categories' => ['Mon'], 'series' => [['name' => 'Sales', 'data' => [1]], ['name' => 'Refunds', 'data' => [0]]]]);
        $this->assertSame(['', 'Sales', 'Refunds'], $categorical['headers']);
        $time = ChartDataTable::from(['series' => [['name' => 'Users', 'data' => [[1767225600000, 4], [1767312000000, 7]]], ['name' => 'Orders', 'data' => [[1767312000000, 2]]]], 'granularity' => 'D']);
        $this->assertSame([['2026-01-01', '4', ''], ['2026-01-02', '7', '2']], $time['rows']);
        $this->assertSame([['1 Dec', '9']], ChartDataTable::from(['labels' => ['1 Dec'], 'datasets' => [['label' => 'New', 'data' => [9]]]])['rows']);
        $this->assertNull(ChartDataTable::from(['series' => []]));
        $this->assertNull(ChartDataTable::from(['series' => 'x']));

        $long = ChartDataTable::from(['categories' => array_map('strval', range(1, 250)), 'series' => [['name' => 'n', 'data' => range(1, 250)]]]);
        $this->assertCount(200, $long['rows']);
        $this->assertTrue($long['truncated']);
        $this->assertSame(250, $long['points']);
    }

    public function test_the_components_are_discoverable(): void
    {
        $tags = array_column((new ComponentCatalogue)->blade(), 'tag');

        foreach (['suggestion-list', 'confirmation', 'reasoning', 'sources', 'inline-citation', 'tool', 'terminal', 'test-results', 'stack-trace', 'checkpoint', 'context-usage', 'file-tree', 'prompt-input', 'toggle-group', 'drawer'] as $name) {
            $this->assertContains("<x-architect::{$name}>", $tags);
        }
    }
}
