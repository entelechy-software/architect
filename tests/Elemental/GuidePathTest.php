<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Mcp\Support\ComponentCatalogue;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\ViewException;
use InvalidArgumentException;

final class GuidePathTest extends TestCase
{
    public function test_it_renders_a_named_guide_with_accessible_controls_and_escaped_steps(): void
    {
        $html = Blade::render(<<<'BLADE'
            <x-architect::guide-path name="review" label="Start guide" :steps="$steps" :overlay="false" />
            BLADE, ['steps' => [
            ['target' => 'review-title', 'title' => 'Review <now>', 'description' => 'Check the review.', 'placement' => 'end'],
        ]]);

        self::assertStringContainsString('data-guide-name="review"', $html);
        self::assertStringContainsString('architectGuidePath(', $html);
        self::assertStringContainsString('role="dialog"', $html);
        self::assertStringContainsString('aria-labelledby="arch-guide-review-title"', $html);
        self::assertStringContainsString('aria-describedby="arch-guide-review-description"', $html);
        self::assertStringContainsString('aria-live="polite" aria-atomic="true"', $html);
        self::assertStringContainsString('target is unavailable', $html);
        self::assertStringContainsString('Start guide', $html);
        self::assertStringContainsString('<noscript>', $html);
        self::assertStringContainsString('href="#review-title">Review &lt;now&gt;</a>: Check the review.', $html);
        self::assertStringNotContainsString('Review <now>', $html);
        self::assertContains('<x-architect::guide-path>', array_column((new ComponentCatalogue)->blade(), 'tag'));
    }

    public function test_invalid_steps_and_options_fail_explicitly(): void
    {
        foreach ([
            ['name' => 'bad name', 'label' => 'Start', 'steps' => [['target' => 'a', 'title' => 'A', 'description' => 'B']]],
            ['name' => 'a', 'label' => '', 'steps' => [['target' => 'a', 'title' => 'A', 'description' => 'B']]],
            ['name' => 'a', 'label' => 'Start', 'steps' => []],
            ['name' => 'a', 'label' => 'Start', 'steps' => [['target' => '#bad', 'title' => 'A', 'description' => 'B']]],
            ['name' => 'a', 'label' => 'Start', 'steps' => [['target' => 'a', 'title' => 'A', 'description' => 'B', 'placement' => 'side']]],
            ['name' => 'a', 'label' => 'Start', 'steps' => [['target' => 'a', 'title' => 'A', 'description' => 'B', 'unknown' => true]]],
        ] as $options) {
            try {
                Blade::render('<x-architect::guide-path :name="$name" :label="$label" :steps="$steps" />', $options);
                self::fail('Invalid guide configuration must be rejected.');
            } catch (ViewException $exception) {
                $cause = $exception;
                while ($cause instanceof ViewException && $cause->getPrevious() !== null) {
                    $cause = $cause->getPrevious();
                }
                self::assertInstanceOf(InvalidArgumentException::class, $cause);
            }
        }
    }
}
