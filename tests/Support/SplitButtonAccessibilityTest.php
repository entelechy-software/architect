<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class SplitButtonAccessibilityTest extends TestCase
{
    public function test_toggle_has_a_label_and_expanded_state(): void
    {
        $html = Blade::render('<x-architect::split-button label="Save report">Copy</x-architect::split-button>');

        $this->assertStringContainsString('aria-label="More actions for Save report"', $html);
        $this->assertStringContainsString(':aria-expanded="open.toString()"', $html);
    }

    public function test_toggle_label_accepts_a_host_translation_override(): void
    {
        app('translator')->addLines([
            'architect.split_button_more_actions' => 'Other options for :label',
        ], 'test', 'architect');
        app()->setLocale('test');

        $html = Blade::render('<x-architect::split-button label="Save report">Copy</x-architect::split-button>');

        $this->assertStringContainsString('aria-label="Other options for Save report"', $html);
    }
}
