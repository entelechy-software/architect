<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Mcp;

use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Support\Maturity;
use Entelechy\Architect\Tests\TestCase;

class PackagedControlMaturityTest extends TestCase
{
    public function test_packaged_maturity_badges_match_the_runtime_registry(): void
    {
        $registry = $this->app->make(ControlRegistry::class);
        $expected = array_keys(array_filter(
            $registry->all(),
            fn ($control) => $control->maturity() !== Maturity::Stable,
        ));
        sort($expected);

        foreach (['architect-status.html', 'architect-form-controls.html'] as $page) {
            $html = file_get_contents(__DIR__.'/../../resources/mcp/docs/'.$page);
            $this->assertIsString($html);
            preg_match_all('/class="maturity-badge maturity-([^"]+)" data-maturity-key="([^"]+)"/', $html, $matches, PREG_SET_ORDER);
            $found = [];
            foreach ($matches as [, $level, $key]) {
                $control = $registry->get($key);
                $this->assertNotNull($control, "$page references unknown control $key");
                $this->assertSame($control->maturity()->value, $level, "$page has a stale badge for $key");
                $found[] = $key;
            }
            $found = array_values(array_unique($found));
            sort($found);
            $this->assertSame($expected, $found, "$page must list all non-Stable controls");
        }
    }
}
