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
        app('translator')->setLoaded(['*' => ['*' => ['fr' => [
            'Rows per page:' => 'Rows translated',
            'Pagination navigation' => 'Navigation translated',
        ]]]]);
        app()->setLocale('fr');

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

    public function test_summary_can_be_reordered_and_translation_markup_is_escaped(): void
    {
        app('translator')->setLoaded(['*' => ['*' => ['fr' => [
            'Showing :from–:to of :total' => '<em>All :total; from :from to :to</em>',
        ]]]]);
        app()->setLocale('fr');

        $html = Blade::render('<x-architect::pagination :paginator="$paginator" />', [
            'paginator' => new LengthAwarePaginator(range(11, 20), 50, 10, 2),
        ]);

        $this->assertMatchesRegularExpression('/&lt;em&gt;All\\s*<strong>50<\\/strong>; from\\s*<strong>11<\\/strong> to\\s*<strong>20<\\/strong>&lt;\\/em&gt;/s', $html);
        $this->assertStringNotContainsString('<em>All', $html);
    }

    public function test_legacy_fragment_translations_remain_a_fallback(): void
    {
        app('translator')->setLoaded(['*' => ['*' => ['fr' => [
            'Showing' => 'Displayed',
            'of' => 'out of',
        ]]]]);
        app()->setLocale('fr');

        $html = Blade::render('<x-architect::pagination :paginator="$paginator" />', [
            'paginator' => new LengthAwarePaginator(range(1, 10), 50, 10, 1),
        ]);

        $this->assertStringContainsString('Displayed', $html);
        $this->assertStringContainsString('out of', $html);
        $this->assertStringContainsString('<strong>50</strong>', $html);
    }

    public function test_summary_numbers_follow_the_active_application_locale(): void
    {
        app()->setLocale('fr');

        $html = Blade::render('<x-architect::pagination :paginator="$paginator" />', [
            'paginator' => new LengthAwarePaginator(range(1, 10), 1234, 10, 1),
        ]);

        $this->assertStringContainsString('1 234', $html);
    }
}
