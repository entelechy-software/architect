<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxList;
use Entelechy\Architect\Forms\Fields\Radio;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class ChoiceGroupAccessibilityTest extends TestCase
{
    public function test_choice_groups_expose_names_hints_and_validation_state(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => ChoiceGroupAccessibilityDefinition::class]);
        $this->checkControls($form->html(), false);
        $form->call('submit')->assertHasErrors(['formData.plan', 'formData.topics']);
        $this->checkControls($form->html(), true);
        $form->set('formData.plan', 'a')->set('formData.topics', ['a'])->call('submit')->assertHasNoErrors();
        $this->checkControls($form->html(), false);
    }

    public function test_checkbox_search_label_is_translatable(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => ['Search :label' => 'Find :label']]],
        ]);
        app()->setLocale('test');

        Livewire::test(FormEngine::class, ['definitionClass' => ChoiceGroupAccessibilityDefinition::class])
            ->assertSee('aria-label="Find Topics"', false);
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
        foreach (['plan' => 'radiogroup', 'topics' => 'group'] as $name => $role) {
            $group = $xpath->query("//*[@role='{$role}' and @aria-labelledby='field-{$name}-label']")->item(0);
            $this->assertNotNull($group);
            $this->assertNotNull($document->getElementById("field-{$name}-label"));
            $expected = "field-{$name}-hint".($invalid ? " field-{$name}-error" : '');
            $this->assertSame($expected, $group->attributes?->getNamedItem('aria-describedby')?->nodeValue);
            $this->assertSame($invalid ? 'true' : null, $group->attributes?->getNamedItem('aria-invalid')?->nodeValue);
            $this->assertSame($name === 'plan' ? 'true' : null, $group->attributes?->getNamedItem('aria-required')?->nodeValue);
            foreach (explode(' ', $expected) as $id) {
                $this->assertNotNull($document->getElementById($id));
            }
        }
        $this->assertSame(1, $xpath->query("//input[@aria-label='Search Topics']")->length);
        $this->assertSame(0, $xpath->query("//div[@role='group']//input[@type='checkbox' and @aria-required='true']")->length);
    }
}

final class ChoiceGroupAccessibilityDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('accessible-choice-groups')->structure([
            Radio::make('plan')->label('Plan')->options(['a' => 'A', 'b' => 'B'])->hint('Select one')->required(),
            CheckboxList::make('topics')->label('Topics')->options(['a' => 'A', 'b' => 'B'])->hint('Select at least one')->searchable()->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
