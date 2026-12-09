<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\ColorPicker;
use Entelechy\Architect\Forms\Fields\DateField;
use Entelechy\Architect\Forms\Fields\DateTimeField;
use Entelechy\Architect\Forms\Fields\DateTimePicker;
use Entelechy\Architect\Forms\Fields\DecimalField;
use Entelechy\Architect\Forms\Fields\DurationField;
use Entelechy\Architect\Forms\Fields\IntegerField;
use Entelechy\Architect\Forms\Fields\NaturalLanguageDateField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TimezoneField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class BasicFieldAccessibilityTest extends TestCase
{
    public function test_controls_describe_hints_errors_and_existing_numeric_feedback(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => BasicFieldAccessibilityFormDefinition::class]);
        $this->checkControls($form->html(), false);
        $form->call('submit')->assertHasErrors([
            'formData.choice', 'formData.date', 'formData.moment', 'formData.meeting', 'formData.timezone',
            'formData.integer', 'formData.decimal', 'formData.consent', 'formData.duration', 'formData.reminder', 'formData.color',
        ]);
        $this->checkControls($form->html(), true);
        $form->set('formData.choice', 'a')->set('formData.date', '01/02/2026')
            ->set('formData.moment', '01/02/2026 10:30')->set('formData.meeting', '01/02/2026 10:30')
            ->set('formData.timezone', 'Europe/London')
            ->set('formData.integer', 1)->set('formData.decimal', 1.5)->set('formData.consent', true)
            ->set('formData.duration', 10)->set('formData.reminder', 'next Friday')->set('formData.color', '#123456')
            ->call('submit')->assertHasNoErrors();
        $this->checkControls($form->html(), false);
    }

    private function checkControls(string $html, bool $invalid): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        foreach (['choice', 'date', 'moment', 'meeting', 'timezone', 'integer', 'decimal', 'consent', 'duration', 'reminder', 'color'] as $name) {
            $control = $document->getElementById("field-{$name}");
            $this->assertNotNull($control);
            $extra = match ($name) {
                'integer' => "field-{$name}-bounds ",
                'decimal' => "field-{$name}-precision ",
                'duration' => "field-{$name}-unit ",
                default => '',
            };
            $expected = $extra."field-{$name}-hint".($invalid ? " field-{$name}-error" : '');
            $this->assertSame($expected, $control->getAttribute('aria-describedby'));
            $this->assertSame($invalid ? 'true' : '', $control->getAttribute('aria-invalid'));
            $this->assertSame('true', $control->getAttribute('aria-required'));
            foreach (explode(' ', $expected) as $id) {
                $description = $document->getElementById($id);
                $this->assertNotNull($description);
                if ($invalid && str_ends_with($id, '-error')) {
                    $this->assertSame('alert', $description->getAttribute('role'));
                }
            }
        }
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query("//label[@for='field-color']")->length);
        $optional = $document->getElementById('field-optional');
        $this->assertNotNull($optional);
        $this->assertFalse($optional->hasAttribute('aria-describedby'));
        $this->assertFalse($optional->hasAttribute('aria-required'));
    }
}

final class BasicFieldAccessibilityFormDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('accessible-basic-fields')->structure([
            SelectField::make('choice')->options(['a' => 'A'])->hint('Choose')->required(),
            DateField::make('date')->hint('Date')->required(),
            DateTimeField::make('moment')->hint('Date and time')->required(),
            DateTimePicker::make('meeting')->withTime()->hint('Meeting time')->required(),
            TimezoneField::make('timezone')->hint('Timezone')->required(),
            IntegerField::make('integer')->hint('Integer')->required(),
            DecimalField::make('decimal')->hint('Decimal')->required(),
            CheckboxField::make('consent')->hint('Confirm')->required(),
            DurationField::make('duration')->hint('Enter duration')->required(),
            NaturalLanguageDateField::make('reminder')->hint('Describe the date')->required(),
            ColorPicker::make('color')->hint('Choose a color')->required(),
            SelectField::make('optional')->options(['a' => 'A']),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
