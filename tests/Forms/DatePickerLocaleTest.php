<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\DateRangeField;
use Entelechy\Architect\Forms\Fields\DateTimeField;
use Entelechy\Architect\Forms\Fields\DateTimePicker;
use Entelechy\Architect\Forms\Fields\DateTimeRangeField;
use Entelechy\Architect\Support\DatePickerLocale;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;
use InvalidArgumentException;

class DatePickerLocaleTest extends TestCase
{
    public function test_configured_locale_reaches_every_picker_without_changing_formats(): void
    {
        config(['architect.date_picker_locale' => 'fr']);
        view()->share('errors', new ViewErrorBag);

        foreach ([
            DateField::make('date'), DateTimeField::make('datetime'),
            DateTimePicker::make('picker'), DateRangeField::make('range'), DateTimeRangeField::make('period'),
        ] as $field) {
            $html = view($field->getViewName(), ['field' => $field, 'get' => fn () => null])->render();
            $this->assertStringContainsString("'fr'", $html);
        }
        $dashboard = view('architect::stats.partials.date-filter', ['dateFrom' => '2026-01-02', 'dateTo' => '2026-01-04'])->render();
        $this->assertStringContainsString("'fr'", $dashboard);
        $this->assertStringContainsString("dateFormat: 'Y-m-d'", $dashboard);
        $this->assertContains('date_format:d/m/Y', DateField::make('date')->getRules());
        $this->assertContains('date_format:d/m/Y H:i', DateTimeField::make('datetime')->getRules());
    }

    public function test_null_keeps_existing_picker_default_and_unknown_values_fail(): void
    {
        config(['architect.date_picker_locale' => null]);
        $this->assertNull(DatePickerLocale::current());
        config(['architect.date_picker_locale' => 'fr_FR']);
        $this->expectException(InvalidArgumentException::class);
        DatePickerLocale::current();
    }
}
