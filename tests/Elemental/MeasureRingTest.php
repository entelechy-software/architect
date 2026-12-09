<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

class MeasureRingTest extends TestCase
{
    public function test_determinate_and_indeterminate_values_have_correct_semantics_and_arcs(): void
    {
        foreach ([
            [null, 'circle', null, null, '33.333333 100'],
            [0, 'circle', '0', '0%', null],
            [25, 'circle', '25', '25%', '25.000000 100'],
            [100, 'circle', '100', '100%', '100.000000 100'],
            [50, 'dashboard', '50', '50%', '37.500000 100'],
        ] as [$value, $variant, $expectedValue, $percentage, $dash]) {
            $html = Blade::render('<x-architect::measure-ring label="Import progress" :value="$value" :variant="$variant" />', compact('value', 'variant'));
            $document = new DOMDocument;
            $previous = libxml_use_internal_errors(true);
            try {
                $document->loadHTML($html);
            } finally {
                libxml_clear_errors();
                libxml_use_internal_errors($previous);
            }
            $xpath = new DOMXPath($document);
            $progress = $xpath->query('//*[@role="progressbar"]')->item(0);
            $this->assertNotNull($progress);
            $this->assertSame('Import progress', $progress->attributes?->getNamedItem('aria-label')?->nodeValue);
            $this->assertSame('100', $progress->attributes?->getNamedItem('aria-valuemax')?->nodeValue);
            $this->assertSame($expectedValue, $progress->attributes?->getNamedItem('aria-valuenow')?->nodeValue);
            $fill = $xpath->query("//*[contains(@class, 'arch-measure-ring__fill')]")->item(0);
            $this->assertSame($dash, $fill?->attributes?->getNamedItem('stroke-dasharray')?->nodeValue);
            if ($percentage !== null) {
                $this->assertStringContainsString($percentage, $html);
            } else {
                $this->assertStringNotContainsString('arch-measure-ring__value', $html);
            }
        }

        $this->assertContains('<x-architect::measure-ring>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_custom_maximum_and_locale_are_used_without_changing_machine_values(): void
    {
        app()->setLocale('fr');
        $html = Blade::render('<x-architect::measure-ring label="Progression" :value="1.25" :max="10" />');
        $this->assertStringContainsString('aria-valuenow="1.25"', $html);
        $this->assertStringContainsString('aria-valuemax="10"', $html);
        $this->assertStringContainsString('12,5', $html);
        $this->assertStringContainsString('12.500000 100', $html);
        $hidden = Blade::render('<x-architect::measure-ring label="Progression" :value="1.25" :max="10" :show-value="false" />');
        $this->assertStringNotContainsString('arch-measure-ring__value', $hidden);
        $this->assertStringContainsString('aria-valuenow="1.25"', $hidden);
    }

    public function test_invalid_inputs_fail_explicitly(): void
    {
        foreach ([
            '<x-architect::measure-ring label="" />',
            '<x-architect::measure-ring label="Progress" :max="0" />',
            '<x-architect::measure-ring label="Progress" :value="-1" />',
            '<x-architect::measure-ring label="Progress" :value="101" />',
            '<x-architect::measure-ring label="Progress" :value="INF" />',
            '<x-architect::measure-ring label="Progress" variant="unknown" />',
        ] as $template) {
            try {
                Blade::render($template);
                $this->fail('Invalid measure ring option should fail.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                $this->assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }
}
