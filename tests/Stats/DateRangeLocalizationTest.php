<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Stats;

use Carbon\CarbonImmutable;
use Entelechy\Architect\Stats\DateRange;
use Entelechy\Architect\Tests\TestCase;

class DateRangeLocalizationTest extends TestCase
{
    public function test_date_range_label_uses_the_current_locale_date_order(): void
    {
        $range = new DateRange(
            CarbonImmutable::parse('2026-03-05'),
            CarbonImmutable::parse('2026-03-31'),
        );

        app()->setLocale('en_US');
        $this->assertSame('03/05/2026 – 03/31/2026', $range->getLabel());

        app()->setLocale('fr');
        $this->assertSame('05/03/2026 – 31/03/2026', $range->getLabel());
    }

    public function test_date_range_label_uses_the_fallback_locale_when_active_locale_is_not_icu_supported(): void
    {
        config(['app.fallback_locale' => 'fr']);
        app()->setLocale('docs-example');

        $range = new DateRange(
            CarbonImmutable::parse('2026-03-05'),
            CarbonImmutable::parse('2026-03-31'),
        );

        $this->assertSame('05/03/2026 – 31/03/2026', $range->getLabel());
    }
}
