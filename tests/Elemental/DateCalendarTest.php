<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Elemental\DateCalendarOptions;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class DateCalendarTest extends TestCase
{
    public function test_it_renders_an_accessible_grid_with_the_options_for_the_script(): void
    {
        $html = Blade::render('<x-architect::date-calendar label="Stay" name="stay" mode="range" :value="[\'start\' => \'2026-12-03\', \'end\' => \'2026-12-06\']" min="2026-12-01" :disabled-weekdays="[0]" timezone="Europe/London" locale="en-GB" :dropdowns="true" :clearable="true" />');

        $this->assertStringContainsString('role="group" aria-label="Stay"', $html);
        $this->assertStringContainsString('x-data="architectDateCalendar(', $html);
        $this->assertStringContainsString('role="grid"', $html);
        $this->assertStringContainsString('role="gridcell"', $html);
        $this->assertStringContainsString('aria-label="Previous month"', $html);
        $this->assertStringContainsString('aria-label="Month"', $html);
        $this->assertStringContainsString('aria-label="Year"', $html);
        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('\u00222026-12-03\u0022', $html);
        $this->assertStringContainsString('Europe\\\\\/London', $html);
        $this->assertStringContainsString('>Clear<', $html);
    }

    public function test_values_take_the_shape_of_their_mode(): void
    {
        $this->assertNull(DateCalendarOptions::value(null, 'single'));
        $this->assertSame('2026-12-05', DateCalendarOptions::value('2026-12-05', 'single'));
        $this->assertSame(['2026-12-03', '2026-12-09'], DateCalendarOptions::value(['2026-12-09', '2026-12-03', '2026-12-03'], 'multiple'));
        $this->assertSame(['start' => null, 'end' => null], DateCalendarOptions::value(null, 'range'));
        $this->assertSame(['start' => '2026-12-05', 'end' => null], DateCalendarOptions::value(['start' => '2026-12-05'], 'range'));
    }

    public function test_invalid_input_is_refused_before_it_can_reach_the_page(): void
    {
        foreach ([
            '<x-architect::date-calendar label="d" name="d" value="2026-02-30" />',
            '<x-architect::date-calendar label="d" name="d" value="2026-2-3" />',
            '<x-architect::date-calendar label="d" name="d" mode="range" :value="[\'start\' => \'2026-12-05\', \'end\' => \'2026-12-01\']" />',
            '<x-architect::date-calendar label="d" name="d" mode="range" :value="[\'end\' => \'2026-12-01\']" />',
            '<x-architect::date-calendar label="d" name="d" mode="multiple" value="2026-12-01" />',
            '<x-architect::date-calendar label="d" name="d" min="2026-12-10" max="2026-12-01" />',
            '<x-architect::date-calendar label="d" name="d" :disabled="[\'x\']" />',
            '<x-architect::date-calendar label="d" name="d" :disabled-weekdays="[7]" />',
            '<x-architect::date-calendar label="d" name="d" :week-starts-on="7" />',
            '<x-architect::date-calendar label="d" name="d" timezone="Mars/Base" />',
            '<x-architect::date-calendar label="d" name="d" locale="en_GB&quot;" />',
            '<x-architect::date-calendar label="d" name="d[0]" />',
            '<x-architect::date-calendar label="" name="d" />',
            '<x-architect::date-calendar label="d" name="d" mode="year" />',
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

    public function test_the_component_is_discoverable(): void
    {
        $this->assertContains('<x-architect::date-calendar>', array_column((new ComponentCatalogue)->blade(), 'tag'));
        $this->assertContains('<x-architect::alert-dialog>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }
}
