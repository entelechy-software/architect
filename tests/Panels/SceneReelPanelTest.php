<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Panels;

use Entelechy\Architect\Panels\Panels\SceneReelPanel;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\HtmlString;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;

final class SceneReelPanelTest extends TestCase
{
    #[Test]
    public function it_renders_arbitrary_slides_with_safe_string_handling(): void
    {
        $panel = SceneReelPanel::make()
            ->title('Stories')
            ->slides([
                '<script>alert(1)</script>',
                new HtmlString('<strong>Trusted slide</strong>'),
                static fn (): string => 'Generated slide',
            ]);

        $html = view('architect::panels.partials.scene-reel', [
            'panel' => $panel,
            'def' => $panel->build(),
        ])->render();

        self::assertStringContainsString('aria-roledescription="carousel"', $html);
        self::assertStringNotContainsString('<script>alert(1)</script>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringContainsString('<strong>Trusted slide</strong>', $html);
        self::assertStringContainsString('Generated slide', $html);
        self::assertStringContainsString('Next slide', $html);
        self::assertStringContainsString('Pause automatic slide rotation', $html);
    }

    #[Test]
    public function empty_loading_error_and_manual_only_states_are_explicit(): void
    {
        $empty = SceneReelPanel::make();
        $emptyHtml = view('architect::panels.partials.scene-reel', [
            'panel' => $empty,
            'def' => $empty->build(),
        ])->render();
        self::assertStringContainsString('No slides to display.', $emptyHtml);
        self::assertStringNotContainsString('Next slide', $emptyHtml);

        $loading = SceneReelPanel::make()->loading()->error('Slides could not be fetched.');
        $loadingHtml = view('architect::panels.partials.scene-reel', [
            'panel' => $loading,
            'def' => $loading->build(),
        ])->render();
        self::assertStringContainsString('role="status"', $loadingHtml);
        self::assertStringContainsString('role="alert"', $loadingHtml);

        $manual = SceneReelPanel::make()->slides(['One', 'Two']);
        self::assertNull($manual->getAutoAdvanceMilliseconds());
        self::assertStringNotContainsString('@click="togglePaused()"', view('architect::panels.partials.scene-reel', [
            'panel' => $manual,
            'def' => $manual->build(),
        ])->render());
    }

    #[Test]
    public function automatic_advance_interval_is_bounded(): void
    {
        foreach ([0, 999, 120001] as $interval) {
            try {
                SceneReelPanel::make()->autoAdvance($interval);
                self::fail('Out-of-range automatic advance intervals must fail.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        self::assertSame(5000, SceneReelPanel::make()->autoAdvance(5000)->getAutoAdvanceMilliseconds());
    }
}
