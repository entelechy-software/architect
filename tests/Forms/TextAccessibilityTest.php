<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\TextareaField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class TextAccessibilityTest extends TestCase
{
    public function test_hints_and_errors_are_associated_with_text_controls(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => TextAccessibilityFormDefinition::class]);
        $this->checkControls($form->html(), false);
        $form->assertDontSee('class="arch-autocomplete" wire:ignore', false)
            ->assertSee('aria-label="Suggestions for Lookup" x-ref="suggestions" wire:ignore', false)
            ->assertSee('x-on:keydown.enter="onEnter($event)"', false)
            ->assertSee('x-on:blur="onBlur()"', false);
        $form->call('submit')->assertHasErrors(['formData.title', 'formData.lookup', 'formData.masked', 'formData.bio']);
        $this->checkControls($form->html(), true);
        $form->set('formData.title', 'A')->set('formData.lookup', 'Alpha')->set('formData.masked', '12-34-56')->set('formData.bio', 'B')->call('submit')->assertHasNoErrors();
        $this->checkControls($form->html(), false);
    }

    public function test_autocomplete_list_name_is_translatable(): void
    {
        app('translator')->addLines([
            'architect.forms_suggestions_for_label' => 'Choices <for> :label',
        ], 'test', 'architect');
        app()->setLocale('test');

        Livewire::test(FormEngine::class, ['definitionClass' => TextAccessibilityFormDefinition::class])
            ->assertSee('aria-label="Choices &lt;for&gt; Lookup"', false);
    }

    protected function setUp(): void
    {
        parent::setUp();

        app('translator')->addLines([
            'architect.forms_suggestions_for_label' => 'Suggestions for :label',
        ], 'en', 'architect');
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
        $autocomplete = $document->getElementById('field-lookup');
        $this->assertNotNull($autocomplete);
        $this->assertSame('combobox', $autocomplete->getAttribute('role'));
        $this->assertSame('list', $autocomplete->getAttribute('aria-autocomplete'));
        $this->assertSame('field-lookup-suggestions', $autocomplete->getAttribute('aria-controls'));
        $this->assertSame('listbox', $document->getElementById('field-lookup-suggestions')?->getAttribute('role'));

        foreach (['title', 'lookup', 'masked', 'bio'] as $name) {
            $input = $xpath->query("//*[@id='field-{$name}']")->item(0);
            $this->assertNotNull($input);
            $expected = "field-{$name}-hint".($invalid ? " field-{$name}-error" : '');
            $this->assertSame($expected, $input->attributes?->getNamedItem('aria-describedby')?->nodeValue);
            $this->assertNotNull($document->getElementById("field-{$name}-hint"));
            $this->assertSame($invalid ? 'true' : null, $input->attributes?->getNamedItem('aria-invalid')?->nodeValue);
            if ($invalid) {
                $this->assertNotNull($document->getElementById("field-{$name}-error"));
            }
        }
    }
}

final class TextAccessibilityFormDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('accessible-text')->structure([
            TextField::make('title')->hint('Provide a title')->required(),
            TextField::make('lookup')->hint('Choose a suggestion')->autocomplete(['Alpha', 'Beta'])->required(),
            TextField::make('masked')->hint('Enter six digits')->mask('sort_code')->required(),
            TextareaField::make('bio')->hint('Provide a description')->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
