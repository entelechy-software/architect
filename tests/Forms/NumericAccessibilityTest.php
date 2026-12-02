<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CurrencyField;
use Entelechy\Architect\Forms\Fields\NumericStepperField;
use Entelechy\Architect\Forms\Fields\PercentageField;
use Entelechy\Architect\Forms\Fields\Slider;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class NumericAccessibilityTest extends TestCase
{
    public function test_numeric_controls_expose_labels_hints_and_errors(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => NumericAccessibilityDefinition::class]);
        $this->checkControls($form->html(), false);
        $form->set('formData.amount', -1)->set('formData.percent', 101)
            ->set('formData.seats', -1)->set('formData.volume', 101)
            ->call('submit')->assertHasErrors(['formData.amount', 'formData.percent', 'formData.seats', 'formData.volume']);
        $this->checkControls($form->html(), true);
        $form->set('formData.amount', 2)->set('formData.percent', 20)
            ->set('formData.seats', 1)->set('formData.volume', 20)->call('submit')->assertHasNoErrors();
        $this->checkControls($form->html(), false);
    }

    public function test_stepper_button_labels_can_be_translated(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => [
                'Decrease :label' => 'Less :label',
                'Increase :label' => 'More :label',
            ]]],
        ]);
        app()->setLocale('test');

        Livewire::test(FormEngine::class, ['definitionClass' => NumericAccessibilityDefinition::class])
            ->assertSee('aria-label="Less Seats"', false)
            ->assertSee('aria-label="More Seats"', false);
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
        $xpath = new DOMXPath($document);
        foreach (['amount', 'percent', 'seats', 'volume'] as $name) {
            $input = $document->getElementById("field-{$name}");
            $this->assertNotNull($input);
            $this->assertSame(1, $xpath->query("//label[@for='field-{$name}']")->length);
            $bounds = in_array($name, ['amount', 'percent'], true) ? "field-{$name}-bounds " : '';
            $expected = $bounds."field-{$name}-hint".($invalid ? " field-{$name}-error" : '');
            $this->assertSame($expected, $input->getAttribute('aria-describedby'));
            $this->assertSame($invalid ? 'true' : '', $input->getAttribute('aria-invalid'));
            foreach (explode(' ', $expected) as $id) {
                $this->assertNotNull($document->getElementById($id));
            }
        }
        $this->assertSame(1, $xpath->query("//button[@aria-label='Decrease Seats']")->length);
        $this->assertSame(1, $xpath->query("//button[@aria-label='Increase Seats']")->length);
    }
}

final class NumericAccessibilityDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('accessible-numeric')->structure([
            CurrencyField::make('amount')->hint('Enter an amount')->min(0)->required(),
            PercentageField::make('percent')->hint('Enter a percentage')->required(),
            NumericStepperField::make('seats')->label('Seats')->hint('Choose seats')->min(0)->required(),
            Slider::make('volume')->hint('Choose volume'),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
