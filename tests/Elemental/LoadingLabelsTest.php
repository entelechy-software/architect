<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class LoadingLabelsTest extends TestCase
{
    public function test_default_labels_and_status_roles_are_preserved(): void
    {
        $loader = Blade::render('<x-architect::loader />');
        $skeleton = Blade::render('<x-architect::skeleton />');

        $this->assertStringContainsString('aria-label="Loading"', $loader);
        $this->assertStringContainsString('aria-label="Loading…"', $skeleton);
        $this->assertStringContainsString('role="status"', $loader);
        $this->assertStringContainsString('role="status"', $skeleton);
    }

    public function test_labels_can_be_translated(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => ['Loading' => 'Chargement']]],
            'architect' => ['architect' => ['test' => ['loading' => 'Veuillez patienter']]],
        ]);
        app()->setLocale('test');

        $this->assertStringContainsString('aria-label="Chargement"', Blade::render('<x-architect::loader />'));
        $this->assertStringContainsString('aria-label="Veuillez patienter"', Blade::render('<x-architect::skeleton />'));
    }

    public function test_hosts_can_override_labels_without_duplicate_attributes(): void
    {
        foreach (['loader', 'skeleton'] as $component) {
            $html = Blade::render('<x-dynamic-component :component="\'architect::\'.$component" aria-label="Loading invoices" class="custom" />', ['component' => $component]);
            $this->assertStringContainsString('aria-label="Loading invoices"', $html);
            $this->assertSame(1, substr_count($html, 'aria-label='));
            $this->assertStringContainsString('role="status"', $html);
            $this->assertStringContainsString('custom', $html);
        }
    }
}
