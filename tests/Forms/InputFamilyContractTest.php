<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\CheckboxList;
use Entelechy\Architect\Forms\Fields\ColorPicker;
use Entelechy\Architect\Forms\Fields\CurrencyField;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\DateRangeField;
use Entelechy\Architect\Forms\Fields\DateTimeField;
use Entelechy\Architect\Forms\Fields\DateTimePicker;
use Entelechy\Architect\Forms\Fields\DateTimeRangeField;
use Entelechy\Architect\Forms\Fields\DecimalField;
use Entelechy\Architect\Forms\Fields\FileUpload;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\MultiSelectField;
use Entelechy\Architect\Forms\Fields\NumericStepperField;
use Entelechy\Architect\Forms\Fields\PercentageField;
use Entelechy\Architect\Forms\Fields\Radio;
use Entelechy\Architect\Forms\Fields\RatingField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\Slider;
use Entelechy\Architect\Forms\Fields\TextareaField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Fields\Toggle;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

/**
 * Phase 3 input-family audit: every core family must expose its hint and validation error to assistive
 * technology through the control that receives focus, and mark that control invalid after a failed submit.
 */
class InputFamilyContractTest extends TestCase
{
    /** @var list<string> */
    private const NAMES = [
        'checkbox', 'checkbox_list', 'color', 'date', 'datetime', 'picker', 'date_range', 'datetime_range',
        'integer', 'decimal', 'stepper', 'currency', 'percentage', 'text', 'textarea', 'radio', 'rating',
        'select', 'multi', 'slider', 'toggle', 'upload',
    ];

    public function test_every_input_family_links_hint_and_error_to_its_control(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => InputFamilyDefinition::class]);
        $this->assertLinked($form->html(), false);

        $form->call('submit')->assertHasErrors(array_map(static fn (string $name): string => 'formData.'.$name, self::NAMES));
        $this->assertLinked($form->html(), true);
    }

    private function assertLinked(string $html, bool $invalid): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);

        foreach (self::NAMES as $name) {
            $controls = $xpath->query("//*[contains(concat(' ', normalize-space(@aria-describedby), ' '), ' field-{$name}-hint ')]");
            $this->assertGreaterThan(0, $controls->length, "{$name} does not describe its control with its hint.");
            foreach ($controls as $control) {
                $described = ' '.$control->getAttribute('aria-describedby').' ';
                $this->assertSame($invalid, str_contains($described, " field-{$name}-error "), "{$name} error association is wrong.");
                $this->assertSame($invalid ? 'true' : '', $control->getAttribute('aria-invalid'), "{$name} invalid state is wrong.");
            }
            $this->assertNotNull($document->getElementById("field-{$name}-hint"));
        }
    }
}

final class InputFamilyDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        $options = ['a' => 'A', 'b' => 'B'];

        return FormBuilder::make('input-family-contract')->structure([
            CheckboxField::make('checkbox')->hint('Hint')->required(),
            CheckboxList::make('checkbox_list')->options($options)->hint('Hint')->required(),
            ColorPicker::make('color')->hint('Hint')->required(),
            DateField::make('date')->hint('Hint')->required(),
            DateTimeField::make('datetime')->hint('Hint')->required(),
            DateTimePicker::make('picker')->hint('Hint')->required(),
            DateRangeField::make('date_range')->hint('Hint')->required(),
            DateTimeRangeField::make('datetime_range')->hint('Hint')->required(),
            IntegerField::make('integer')->hint('Hint')->required(),
            DecimalField::make('decimal')->hint('Hint')->required(),
            NumericStepperField::make('stepper')->hint('Hint')->required(),
            CurrencyField::make('currency')->hint('Hint')->required(),
            PercentageField::make('percentage')->hint('Hint')->required(),
            TextField::make('text')->hint('Hint')->required(),
            TextareaField::make('textarea')->hint('Hint')->required(),
            Radio::make('radio')->options($options)->hint('Hint')->required(),
            RatingField::make('rating')->hint('Hint')->required(),
            SelectField::make('select')->options($options)->hint('Hint')->required(),
            MultiSelectField::make('multi')->options($options)->hint('Hint')->required(),
            Slider::make('slider')->hint('Hint')->required(),
            Toggle::make('toggle')->hint('Hint')->required(),
            FileUpload::make('upload')->hint('Hint')->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
