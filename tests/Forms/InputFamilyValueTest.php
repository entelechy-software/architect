<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\CheckboxList;
use Entelechy\Architect\Forms\Fields\ColorPicker;
use Entelechy\Architect\Forms\Fields\NumericStepperField;
use Entelechy\Architect\Forms\Fields\Slider;
use Entelechy\Architect\Forms\Fields\ToggleButtons;
use Entelechy\Architect\Forms\Validation\NumericStep;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;

class InputFamilyValueTest extends TestCase
{
    public function test_option_lists_reject_unknown_submitted_values(): void
    {
        $options = ['a' => 'A', 'b' => 'B'];
        foreach ([CheckboxList::make('x')->options($options), ToggleButtons::make('x')->options($options)->multiple()] as $field) {
            $this->assertTrue($this->passes($field->getRules(), ['a', 'b']));
            $this->assertFalse($this->passes($field->getRules(), ['a', 'zzz']));
        }
        $this->assertFalse($this->passes(ToggleButtons::make('x')->options($options)->getRules(), 'zzz'));
        $this->assertTrue($this->passes(ToggleButtons::make('x')->options($options)->getRules(), 'b'));
    }

    public function test_steps_are_enforced_from_the_minimum_including_decimals(): void
    {
        $slider = Slider::make('x')->min(1)->max(10)->step(0.5);
        foreach ([1, 1.5, 9.5, 10] as $value) {
            $this->assertTrue($this->passes($slider->getRules(), $value), (string) $value);
        }
        $this->assertFalse($this->passes($slider->getRules(), 1.25));
        $this->assertTrue($this->passes(Slider::make('x')->min(0)->max(1)->step(0.1)->getRules(), 0.3));

        $stepper = NumericStepperField::make('x')->min(2)->max(20)->step(3);
        $this->assertTrue($this->passes($stepper->getRules(), 5));
        $this->assertFalse($this->passes($stepper->getRules(), 6));

        $this->expectException(InvalidArgumentException::class);
        new NumericStep(0);
    }

    public function test_colours_follow_the_configured_notation_and_alpha_option(): void
    {
        $hex = ColorPicker::make('x');
        $this->assertTrue($this->passes($hex->getRules(), '#0ea5e9'));
        $this->assertTrue($this->passes($hex->getRules(), '#fff'));
        $this->assertFalse($this->passes($hex->getRules(), '#0ea5e980'));
        $this->assertFalse($this->passes($hex->getRules(), 'red'));
        $this->assertTrue($this->passes($hex->withAlpha()->getRules(), '#0ea5e980'));

        $rgb = ColorPicker::make('x')->format('rgb');
        $this->assertTrue($this->passes($rgb->getRules(), 'rgb(51, 102, 204)'));
        $this->assertFalse($this->passes($rgb->getRules(), 'rgb(300, 0, 0)'));
        $this->assertFalse($this->passes($rgb->getRules(), 'rgba(1, 2, 3, 0.5)'));
        $this->assertTrue($this->passes($rgb->withAlpha()->getRules(), 'rgba(1, 2, 3, 0.5)'));
        $this->assertFalse($this->passes($rgb->getRules(), '#ffffff'));

        $hsl = ColorPicker::make('x')->format('hsl');
        $this->assertTrue($this->passes($hsl->getRules(), 'hsl(220, 60%, 50%)'));
        $this->assertFalse($this->passes($hsl->getRules(), 'hsl(220, 160%, 50%)'));

        $this->expectException(InvalidArgumentException::class);
        ColorPicker::make('x')->format('cmyk');
    }

    /** @param array<int, mixed> $rules */
    private function passes(array $rules, mixed $value): bool
    {
        return Validator::make(['x' => $value], ['x' => $rules])->passes();
    }
}
