<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\Toggle;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\ViewErrorBag;
use Livewire\Livewire;

class ToggleTest extends TestCase
{
    public function test_label_precedes_and_is_associated_with_the_switch(): void
    {
        view()->share('errors', new ViewErrorBag);
        $field = Toggle::make('is_active')->label('Active')->hint('Enable this account.');

        $html = (string) $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('for="field-is_active"', false)
            ->assertSee('id="field-is_active"', false)
            ->assertSee('role="switch"', false)
            ->assertSee(':aria-checked="on ? \'true\' : \'false\'"', false)
            ->assertSee('@click="on = !on"', false)
            ->assertSee('Enable this account.');

        $this->assertSame(1, substr_count($html, 'class="arch-field__label"'));
        $this->assertLessThan(strpos($html, 'class="arch-toggle"'), strpos($html, 'class="arch-field__label"'));
    }

    public function test_state_labels_are_safely_encoded_and_errors_use_the_shared_wrapper(): void
    {
        $this->withViewErrors(['formData.is_active' => 'Invalid active state.']);
        $field = Toggle::make('is_active')->onLabel("It's active")->offLabel('Not "active"');

        $this->view($field->getViewName(), ['field' => $field])
            ->assertSee('\u0027', false)
            ->assertSee('\u0022', false)
            ->assertSee('data-invalid="true"', false)
            ->assertSee('Invalid active state.');
    }

    public function test_required_switch_associates_feedback_and_validates(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => ToggleAccessibilityDefinition::class]);
        $this->assertSwitchFeedback($form->html(), false);
        $form->set('formData.agree', false)->call('submit')->assertHasErrors(['formData.agree']);
        $this->assertSwitchFeedback($form->html(), true);
        $form->set('formData.agree', true)->call('submit')->assertHasNoErrors();
        $this->assertSwitchFeedback($form->html(), false);
    }

    public function test_custom_rules_and_default_translations_are_used(): void
    {
        $optional = Toggle::make('x')->getRules();
        $this->assertTrue(Validator::make(['x' => null], ['x' => $optional])->passes());
        $this->assertTrue(Validator::make(['x' => false], ['x' => $optional])->passes());
        $custom = Toggle::make('x')->rules('prohibited')->getRules();
        $this->assertFalse(Validator::make(['x' => true], ['x' => $custom])->passes());
        app('translator')->addLines([
            'architect.form_toggle_on' => 'Enabled',
            'architect.form_toggle_off' => 'Disabled',
        ], 'test', 'architect');
        app()->setLocale('test');
        $this->assertSame('Enabled', Toggle::make('x')->getOnLabel());
        $this->assertSame('Disabled', Toggle::make('x')->getOffLabel());
        $this->assertSame('On', Toggle::make('x')->onLabel('On')->getOnLabel());
        $this->assertSame('Off', Toggle::make('x')->offLabel('Off')->getOffLabel());
    }

    private function assertSwitchFeedback(string $html, bool $invalid): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $switch = $document->getElementById('field-agree');
        $this->assertNotNull($switch);
        $this->assertSame('true', $switch->getAttribute('aria-required'));
        $this->assertSame($invalid ? 'true' : '', $switch->getAttribute('aria-invalid'));
        $this->assertSame('field-agree-hint'.($invalid ? ' field-agree-error' : ''), $switch->getAttribute('aria-describedby'));
        $this->assertNotNull($document->getElementById('field-agree-hint'));
        if ($invalid) {
            $this->assertNotNull($document->getElementById('field-agree-error'));
        }
    }
}

final class ToggleAccessibilityDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('accessible-toggle')->structure([
            Toggle::make('agree')->label('Agree')->hint('Turn on to continue')->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
