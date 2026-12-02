<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CascadingSelectField;
use Entelechy\Architect\Forms\Fields\DateRangeField;
use Entelechy\Architect\Forms\Fields\DateTimeRangeField;
use Entelechy\Architect\Forms\Fields\MultiSelectField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class RangeChoiceAccessibilityTest extends TestCase
{
    public function test_ranges_and_choice_controls_link_hints_and_validation_errors(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => RangeChoiceAccessibilityDefinition::class]);
        $this->checkControls($form->html(), false);
        $form->call('submit')->assertHasErrors(['formData.dates', 'formData.times', 'formData.items', 'formData.child']);
        $this->checkControls($form->html(), true);
        $form->set('formData.dates', ['start' => '01/01/2026', 'end' => '02/01/2026'])
            ->set('formData.times', ['start' => '01/01/2026 10:00', 'end' => '02/01/2026 10:00'])
            ->set('formData.items', ['a'])->set('formData.child', 'a')->call('submit')->assertHasNoErrors();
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

        foreach (['dates' => ['', '-end'], 'times' => ['', '-end'], 'items' => [''], 'child' => ['']] as $name => $suffixes) {
            foreach ($suffixes as $suffix) {
                $control = $document->getElementById("field-{$name}{$suffix}");
                $this->assertNotNull($control);
                $expected = "field-{$name}-hint".($invalid ? " field-{$name}-error" : '');
                $this->assertSame($expected, $control->getAttribute('aria-describedby'));
                $this->assertSame($invalid ? 'true' : '', $control->getAttribute('aria-invalid'));
                $this->assertSame('true', $control->getAttribute('aria-required'));
                foreach (explode(' ', $expected) as $id) {
                    $this->assertNotNull($document->getElementById($id));
                }
            }
        }
    }
}

final class RangeChoiceAccessibilityDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('accessible-range-choice')->structure([
            DateRangeField::make('dates')->hint('Choose dates')->required(),
            DateTimeRangeField::make('times')->hint('Choose times')->required(),
            MultiSelectField::make('items')->options(['a' => 'A'])->hint('Choose items')->required(),
            CascadingSelectField::make('child')->cascadeFrom('items')->optionsFor(fn () => ['a' => 'A'])->hint('Choose a child')->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
