<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\DateRangeField;
use Entelechy\Architect\Forms\Fields\DateTimeRangeField;
use Entelechy\Architect\Forms\Fields\TimezoneField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class RangeAndTimezoneTest extends TestCase
{
    public function test_valid_values_round_trip_and_picker_markup_is_rendered(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => RangeTimezoneFormDefinition::class])
            ->assertSee('architectDateRange')
            ->assertSee('datalist')
            ->set('formData.dates', ['start' => '01/01/2026', 'end' => '31/12/2026'])
            ->set('formData.times', ['start' => '01/02/2026 09:00', 'end' => '01/02/2026 10:30'])
            ->set('formData.zone', 'Europe/London')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('Europe/London', RangeTimezoneFormDefinition::$saved['zone']);
        $this->assertSame(['start' => '01/01/2026', 'end' => '31/12/2026'], RangeTimezoneFormDefinition::$saved['dates']);
    }

    public function test_dates_require_real_ordered_endpoints_within_bounds(): void
    {
        $invalid = [
            ['start' => '31/02/2026', 'end' => '01/03/2026'],
            ['start' => '02/03/2026', 'end' => '01/03/2026'],
            ['start' => '31/12/2025', 'end' => '01/01/2026'],
            ['start' => '01/12/2026', 'end' => '01/01/2027'],
            ['start' => '01/01/2026', 'end' => ''],
            ['first' => '01/01/2026', 'last' => '02/01/2026'],
        ];
        foreach ($invalid as $range) {
            Livewire::test(FormEngine::class, ['definitionClass' => RangeTimezoneFormDefinition::class])
                ->set('formData.dates', $range)
                ->call('submit')
                ->assertHasErrors(['formData.dates']);
        }
    }

    public function test_datetime_range_and_timezone_reject_invalid_values(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => RangeTimezoneFormDefinition::class])
            ->set('formData.times', ['start' => '01/02/2026 10:00', 'end' => '01/02/2026 09:00'])
            ->set('formData.zone', 'not/a-timezone')
            ->call('submit')
            ->assertHasErrors(['formData.times', 'formData.zone']);

        Livewire::test(FormEngine::class, ['definitionClass' => RangeTimezoneFormDefinition::class])
            ->set('formData.times', ['start' => '29/02/2026 25:00', 'end' => '01/03/2026 10:00'])
            ->call('submit')
            ->assertHasErrors(['formData.times']);
    }

    public function test_range_errors_mark_both_inputs_and_share_the_error_message(): void
    {
        $html = Livewire::test(FormEngine::class, ['definitionClass' => RangeTimezoneFormDefinition::class])
            ->set('formData.dates', ['start' => '02/03/2026', 'end' => '01/03/2026'])
            ->set('formData.times', ['start' => '01/02/2026 10:00', 'end' => '01/02/2026 09:00'])
            ->call('submit')
            ->assertHasErrors(['formData.dates', 'formData.times'])
            ->html();

        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);

        foreach (['dates', 'times'] as $name) {
            $wrapper = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' arch-field ')][.//input[@id='field-{$name}']]");
            $this->assertNotFalse($wrapper);
            $this->assertSame('true', $wrapper->item(0)?->attributes?->getNamedItem('data-invalid')?->nodeValue);
            $inputs = $xpath->query("//div[contains(concat(' ', normalize-space(@class), ' '), ' arch-range-input ')][.//input[@id='field-{$name}']]//input[@aria-invalid='true' and @aria-describedby='field-{$name}-error']");
            $this->assertNotFalse($inputs);
            $this->assertCount(2, $inputs);
            $this->assertNotNull($document->getElementById("field-{$name}-error"));
        }
    }

    public function test_optional_ranges_and_timezone_can_be_empty(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => RangeTimezoneFormDefinition::class])
            ->call('submit')
            ->assertHasNoErrors();
    }

    public function test_invalid_configured_bound_fails_early(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        DateRangeField::make('dates')->minDate('2026-02-31');
    }
}

final class RangeTimezoneFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $saved = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('range-timezone-test')
            ->structure([
                DateRangeField::make('dates')->minDate('2026-01-01')->maxDate('2026-12-31'),
                DateTimeRangeField::make('times'),
                TimezoneField::make('zone'),
            ])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
