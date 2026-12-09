<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\PasswordStrengthField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class PasswordRevealTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    private function html(PasswordStrengthField $field): string
    {
        RevealFormDefinition::$field = $field;

        return Livewire::test(FormEngine::class, ['definitionClass' => RevealFormDefinition::class])->html();
    }

    public function test_the_toggle_is_opt_in_and_off_by_default(): void
    {
        $this->assertFalse(PasswordStrengthField::make('p')->hasShowToggle());
        $this->assertTrue(PasswordStrengthField::make('p')->showToggle()->hasShowToggle());
        $this->assertFalse(PasswordStrengthField::make('p')->showToggle()->showToggle(false)->hasShowToggle());

        $this->assertStringNotContainsString('toggleReveal()', $this->html(PasswordStrengthField::make('p')));
    }

    public function test_a_revealable_field_renders_an_accessible_toggle_button(): void
    {
        $html = $this->html(PasswordStrengthField::make('p')->showToggle());

        $this->assertStringContainsString('x-on:click="toggleReveal()"', $html);
        $this->assertStringContainsString(':aria-pressed="revealed', $html);
        $this->assertStringContainsString('aria-controls="field-p"', $html);
        $this->assertStringContainsString('Show password', $html);
        $this->assertStringContainsString(':type="revealed ? \'text\' : \'password\'"', $html);
    }

    public function test_the_strength_display_can_be_switched_off_leaving_a_plain_password_input(): void
    {
        $this->assertTrue(PasswordStrengthField::make('p')->isStrengthShown());
        $this->assertFalse(PasswordStrengthField::make('p')->showStrength(false)->isStrengthShown());

        $html = $this->html(PasswordStrengthField::make('p')->requireNumbers()->showStrength(false)->showToggle());

        $this->assertStringNotContainsString('arch-password-strength__meter', $html);
        $this->assertStringNotContainsString('arch-password-strength__requirements', $html);
        $this->assertStringNotContainsString('A number', $html);
        $this->assertStringContainsString('toggleReveal()', $html);
        $this->assertStringContainsString(':type="revealed', $html);

        $shown = $this->html(PasswordStrengthField::make('p')->requireNumbers());
        $this->assertStringContainsString('arch-password-strength__meter', $shown);
        $this->assertStringContainsString('A number', $shown);
    }

    public function test_the_confirmation_input_is_revealed_together_with_the_password(): void
    {
        $html = $this->html(PasswordStrengthField::make('p')->showToggle()->requireConfirmation());

        $this->assertSame(2, substr_count($html, ':type="revealed ? \'text\' : \'password\'"'));
        $this->assertStringContainsString('x-on:input="onConfirmInput($event.target.value)"', $html);
        $this->assertStringContainsString('autocomplete="new-password"', $html);
    }

    public function test_password_input_describes_validation_feedback_through_livewire_updates(): void
    {
        RevealFormDefinition::$field = PasswordStrengthField::make('p')->hint('Use a strong password')->required()->showToggle()->requireNumbers();
        $form = Livewire::test(FormEngine::class, ['definitionClass' => RevealFormDefinition::class]);
        $this->assertPasswordFeedback($form->html(), false);
        $form->call('submit')->assertHasErrors(['formData.p']);
        $this->assertPasswordFeedback($form->html(), true);
        $form->set('formData.p', 'Password1234')->call('submit')->assertHasNoErrors();
        $this->assertPasswordFeedback($form->html(), false);
        $form->assertDontSee('class="arch-password-strength" wire:ignore', false)
            ->assertSee('x-ref="meter" wire:ignore', false);
    }

    public function test_strength_labels_are_translated_and_serialized_safely(): void
    {
        app('translator')->addLines([
            'architect.forms_very_weak' => "It's weak",
            'architect.forms_weak' => 'Below average',
            'architect.forms_fair' => 'Moderate',
            'architect.forms_strong' => 'Good',
            'architect.forms_very_strong' => 'Excellent',
        ], 'test', 'architect');
        app()->setLocale('test');

        $html = $this->html(PasswordStrengthField::make('p'));
        $this->assertStringContainsString('It\\\\u0027s weak', $html);
        $this->assertStringContainsString('Below average', $html);
        $this->assertStringContainsString('Moderate', $html);
        $this->assertStringContainsString('Good', $html);
        $this->assertStringContainsString('Excellent', $html);
    }

    private function assertPasswordFeedback(string $html, bool $invalid): void
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $input = $document->getElementById('field-p');
        $this->assertNotNull($input);
        $this->assertSame('true', $input->getAttribute('aria-required'));
        $this->assertSame($invalid ? 'true' : '', $input->getAttribute('aria-invalid'));
        $this->assertSame('field-p-hint'.($invalid ? ' field-p-error' : ''), $input->getAttribute('aria-describedby'));
        $this->assertNotNull($document->getElementById('field-p-hint'));
        if ($invalid) {
            $this->assertNotNull($document->getElementById('field-p-error'));
        }
    }
}

final class RevealFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('reveal')->structure([self::$field])->saveUsing(fn (array $data) => null)->build();
    }
}
