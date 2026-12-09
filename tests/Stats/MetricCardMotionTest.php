<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Stats;

use Entelechy\Architect\Stats\Elements\MetricCard;
use Entelechy\Architect\Tests\TestCase;

class MetricCardMotionTest extends TestCase
{
    public function test_numeric_static_card_uses_count_up_and_preserves_server_rendered_value(): void
    {
        $html = view('architect::stats.partials.metric-card', [
            'item' => ['card' => MetricCard::make('Revenue'), 'value' => 1234.5, 'live' => false],
        ])->render();

        $this->assertStringContainsString('architectCountUp(1234.5)', $html);
        $this->assertStringContainsString('>1234.5</p>', $html);
    }

    public function test_disabled_live_and_non_numeric_cards_do_not_animate(): void
    {
        foreach ([
            ['card' => MetricCard::make('Disabled')->countUp(false), 'value' => 42, 'live' => false],
            ['card' => MetricCard::make('Live'), 'value' => 42, 'live' => true],
            ['card' => MetricCard::make('Text'), 'value' => 'Ready', 'live' => false],
        ] as $item) {
            $this->assertStringNotContainsString('architectCountUp(', view('architect::stats.partials.metric-card', compact('item'))->render());
        }

        config(['architect.animations' => false]);
        $item = ['card' => MetricCard::make('Config'), 'value' => 42, 'live' => false];
        $this->assertStringNotContainsString('architectCountUp(', view('architect::stats.partials.metric-card', compact('item'))->render());
    }

    public function test_trend_direction_is_textual_and_the_arrow_is_decorative(): void
    {
        foreach ([
            [2.5, '+2.5% vs prior period'],
            [-2.5, '-2.5% vs prior period'],
        ] as [$trend, $expected]) {
            $html = view('architect::stats.partials.metric-card', [
                'item' => ['card' => MetricCard::make('Revenue')->trend($trend), 'value' => 42, 'live' => false],
            ])->render();

            $this->assertStringContainsString($expected, $html);
            $this->assertStringContainsString('aria-hidden="true"', $html);
        }
    }
}
