<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Elemental;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;

class PaginationAccessibilityTest extends TestCase
{
    public function test_default_navigation_name_is_a_string_without_a_custom_translation(): void
    {
        $html = Blade::render('<x-architect::pagination :paginator="$paginator" />', [
            'paginator' => new LengthAwarePaginator(range(1, 10), 50, 10, 1),
        ]);

        $this->assertStringContainsString('aria-label="Pagination navigation"', $html);
    }

    public function test_per_page_select_and_navigation_have_translated_names(): void
    {
        app('translator')->setLoaded(['*' => ['*' => ['test' => [
            'Rows per page:' => 'Rows translated',
            'Pagination navigation' => 'Navigation translated',
        ]]]]);
        app()->setLocale('test');

        $html = Blade::render('<x-architect::pagination :paginator="$paginator" :page-options="[10, 25]" />', [
            'paginator' => new LengthAwarePaginator(range(1, 10), 50, 10, 1),
        ]);

        $this->assertStringContainsString('aria-label="Rows translated"', $html);
        $this->assertStringContainsString('aria-label="Navigation translated"', $html);
        $this->assertStringContainsString('wire:model.live="perPage"', $html);
        $this->assertStringContainsString('wire:click="nextPage"', $html);
    }

    public function test_single_page_without_options_omits_navigation_and_select(): void
    {
        $html = Blade::render('<x-architect::pagination :paginator="$paginator" />', [
            'paginator' => new LengthAwarePaginator([1], 1, 10, 1),
        ]);

        $this->assertStringNotContainsString('<select', $html);
        $this->assertStringNotContainsString('<nav', $html);
    }
}
