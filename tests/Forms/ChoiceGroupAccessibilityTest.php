<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\ButtonGroupField;
use Entelechy\Architect\Forms\Fields\CheckboxList;
use Entelechy\Architect\Forms\Fields\Radio;
use Entelechy\Architect\Forms\Fields\RatingField;
use Entelechy\Architect\Forms\Fields\SegmentedControlField;
use Entelechy\Architect\Forms\Fields\ToggleButtons;
use Entelechy\Architect\Forms\Fields\YesNoUnknownField;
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
        $form->call('submit')->assertHasErrors(['formData.plan', 'formData.topics', 'formData.size', 'formData.status', 'formData.view', 'formData.views', 'formData.rating', 'formData.alignment']);
        $this->checkControls($form->html(), true);
        $form->set('formData.plan', 'a')->set('formData.topics', ['a'])->set('formData.size', 'a')
            ->set('formData.status', 'yes')->set('formData.view', 'a')->set('formData.views', ['a'])
            ->set('formData.rating', 3)->set('formData.alignment', 'a')->call('submit')->assertHasNoErrors();
        $this->checkControls($form->html(), false);
    }

    public function test_checkbox_search_label_is_translatable(): void
    {
        app('translator')->addLines([
            'architect.forms_search_label' => 'Find :label',
        ], 'test', 'architect');
        app()->setLocale('test');

        Livewire::test(FormEngine::class, ['definitionClass' => ChoiceGroupAccessibilityDefinition::class])
            ->assertSee('aria-label="Find Topics"', false);
    }

    public function test_three_state_defaults_are_translated_without_changing_explicit_labels(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => ['Yes' => 'Affirmative', 'No' => 'Negative', 'Not known' => 'Uncertain']]],
        ]);
        app('translator')->addLines([
            'architect.form_yes' => 'Affirmative',
            'architect.form_no' => 'Negative',
            'architect.form_not_known' => 'Uncertain',
        ], 'test', 'architect');
        app()->setLocale('test');

        $default = YesNoUnknownField::make('status');
        $this->assertSame(['Affirmative', 'Negative', 'Uncertain'], [$default->getYesLabel(), $default->getNoLabel(), $default->getUnknownLabel()]);
        $custom = $default->labels('Yes', 'No', 'Not known');
        $this->assertSame(['Yes', 'No', 'Not known'], [$custom->getYesLabel(), $custom->getNoLabel(), $custom->getUnknownLabel()]);
        Livewire::test(FormEngine::class, ['definitionClass' => ChoiceGroupAccessibilityDefinition::class])
            ->assertSee('Affirmative')->assertSee('Negative')->assertSee('Uncertain');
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
        foreach (['plan' => 'radiogroup', 'topics' => 'group', 'size' => 'radiogroup', 'status' => 'radiogroup', 'view' => 'group', 'views' => 'group', 'rating' => 'radiogroup', 'alignment' => 'radiogroup'] as $name => $role) {
            $group = $xpath->query("//*[@role='{$role}' and @aria-labelledby='field-{$name}-label']")->item(0);
            $this->assertNotNull($group);
            $this->assertNotNull($document->getElementById("field-{$name}-label"));
            $expected = "field-{$name}-hint".($invalid ? " field-{$name}-error" : '');
            $this->assertSame($expected, $group->attributes?->getNamedItem('aria-describedby')?->nodeValue);
            $this->assertSame($invalid ? 'true' : null, $group->attributes?->getNamedItem('aria-invalid')?->nodeValue);
            $this->assertSame($role === 'radiogroup' ? 'true' : null, $group->attributes?->getNamedItem('aria-required')?->nodeValue);
            foreach (explode(' ', $expected) as $id) {
                $description = $document->getElementById($id);
                $this->assertNotNull($description);
                if ($invalid && str_ends_with($id, '-error')) {
                    $this->assertSame('alert', $description->getAttribute('role'));
                }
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
            SegmentedControlField::make('size')->label('Size')->options(['a' => 'A', 'b' => 'B'])->hint('Choose a size')->required(),
            YesNoUnknownField::make('status')->label('Status')->hint('Choose a status')->required(),
            ToggleButtons::make('view')->label('View')->options(['a' => 'A', 'b' => 'B'])->hint('Choose a view')->required(),
            ToggleButtons::make('views')->label('Views')->options(['a' => 'A', 'b' => 'B'])->hint('Choose views')->multiple()->required(),
            RatingField::make('rating')->label('Rating')->hint('Choose a rating')->required(),
            ButtonGroupField::make('alignment')->label('Alignment')->options(['a' => 'A', 'b' => 'B'])->hint('Choose alignment')->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
