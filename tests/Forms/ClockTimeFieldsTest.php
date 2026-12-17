<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\TimeOfDayField;
use Entelechy\Architect\Forms\Fields\TimeSpanField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Input;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Validation\ClockTime;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Livewire\Livewire;

class ClockTimeFieldsTest extends TestCase
{
    public function test_time_only_validation_covers_midnight_seconds_bounds_steps_and_disabled_values(): void
    {
        $field = TimeOfDayField::make('time')->seconds()->interval(30)->bounds('22:00', '02:00')->disabledTimes(['00:00:30']);
        foreach (['22:00', '23:59:30', '00:00', '02:00'] as $time) {
            $this->assertTrue(Validator::make(['time' => $time], ['time' => $field->getRules()])->passes(), $time);
        }
        foreach (['12:00', '00:00:30', '23:59:15', '24:00', '00:60', '2026-01-01 00:00'] as $time) {
            $this->assertTrue(Validator::make(['time' => $time], ['time' => $field->getRules()])->fails(), $time);
        }
    }

    public function test_range_validation_distinguishes_overnight_incomplete_and_empty_values(): void
    {
        $normal = TimeSpanField::make('span')->required();
        $overnight = $normal->allowOvernight();
        $range = ['start' => '23:30', 'end' => '00:30'];
        $this->assertTrue(Validator::make(['span' => $range], ['span' => $normal->getRules()])->fails());
        $this->assertTrue(Validator::make(['span' => $range], ['span' => $overnight->getRules()])->passes());
        $this->assertTrue(Validator::make(['span' => ['start' => '09:00', 'end' => '']], ['span' => $overnight->getRules()])->fails());
        $this->assertTrue(Validator::make(['span' => ['start' => '', 'end' => '']], ['span' => $normal->getRules()])->fails());
        $this->assertTrue(Validator::make(['span' => ['start' => '', 'end' => '']], ['span' => TimeSpanField::make('span')->getRules()])->passes());
    }

    public function test_invalid_configuration_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TimeOfDayField::make('time')->interval(15)->getRules();
    }

    public function test_options_are_immutable_and_fields_are_discoverable(): void
    {
        $original = TimeOfDayField::make('time');
        $modified = $original->seconds()->interval(1)->disabledTimes(['00:00:01'])->displayFormat('12h');
        $this->assertSame(60, $original->getTimeStep());
        $this->assertSame('native', $original->getDisplayFormat());
        $this->assertSame('12h', $modified->getDisplayFormat());
        $this->assertSame(1, $modified->getTimeStep());
        $this->assertTrue(Validator::make(['time' => '00:00:01'], ['time' => $modified->getRules()])->fails());
        $this->assertInstanceOf(TimeOfDayField::class, Input::type('time-of-day'));
        $this->assertInstanceOf(TimeSpanField::class, Input::type('time-span'));
    }

    public function test_invalid_display_format_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        TimeOfDayField::make('time')->displayFormat('automatic');
    }

    public function test_non_string_disabled_time_is_rejected_explicitly(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ClockTime(disabled: [123]);
    }

    public function test_form_engine_renders_and_validates_both_fields(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => ClockTimeDefinition::class]);
        $form->assertSee('type="time"', false)
            ->assertSee('step="900"', false)
            ->assertSee('x-model="start"', false)
            ->assertSee('field-formatted-clock-format', false)
            ->set('formData.at', '00:15')
            ->set('formData.shift', ['start' => '23:30', 'end' => '00:30'])
            ->call('submit')->assertHasNoErrors();
        $form->set('formData.at', '00:20')->call('submit')->assertHasErrors(['formData.at']);
        $form->set('formData.at', '00:15')
            ->set('formData.formatted', '__invalid_clock__:12:30')
            ->call('submit')->assertHasErrors(['formData.formatted']);
        $form->set('formData.formatted', '12:30')->call('submit')->assertHasNoErrors();
    }

    public function test_a_typed_time_span_lays_out_both_inputs_side_by_side(): void
    {
        $html = Livewire::test(FormEngine::class, ['definitionClass' => ClockTimeDefinition::class])->html();

        $this->assertSame(1, preg_match('/<div class="arch-range-input"[^>]*aria-labelledby="field-typed-label".*?<\/div>/s', $html, $range));
        // The range's flex items are the clock wrappers, so they carry the class that lets them grow (a bare span collapsed to its padding).
        $this->assertSame(2, substr_count($range[0], '<span class="arch-clock-input"'));
        $this->assertSame(1, substr_count($range[0], 'arch-range-input__separator'));
        $this->assertStringContainsString('id="field-typed"', $range[0]);
        $this->assertStringContainsString('id="field-typed-end"', $range[0]);
    }
}

final class ClockTimeDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('clock-time')->structure([
            TimeOfDayField::make('at')->label('Time')->interval(900)->required(),
            TimeSpanField::make('shift')->label('Shift')->allowOvernight()->required(),
            TimeOfDayField::make('formatted')->label('Formatted')->displayFormat('12h'),
            TimeSpanField::make('typed')->label('Typed shift')->displayFormat('24h'),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
