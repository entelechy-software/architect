<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\PasswordStrengthField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

class PasswordRequirementsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    /** @return array<int, string> */
    private function errorsFor(PasswordStrengthField $field, string $value): array
    {
        PasswordFormDefinition::$field = $field;
        $component = Livewire::test(FormEngine::class, ['definitionClass' => PasswordFormDefinition::class])
            ->set('formData.pw', $value)
            ->call('submit');

        return array_values($component->errors()->get('formData.pw'));
    }

    public function test_without_requirements_only_the_minimum_length_applies(): void
    {
        $field = PasswordStrengthField::make('pw')->minLength(8);

        $this->assertContains('min:8', $field->getRules());
        $this->assertSame([], $field->getRequirementKeys());
        $this->assertSame([], $this->errorsFor($field, 'alllowercase'));
    }

    public function test_each_requirement_is_enforced_on_the_server(): void
    {
        $field = PasswordStrengthField::make('pw')->minLength(8)->requireMixedCase()->requireNumbers()->requireSymbols();

        $this->assertSame([], $this->errorsFor($field, 'Abcdef1!x'));
        $this->assertNotSame([], $this->errorsFor($field, 'abcdef1!x'), 'needs an uppercase letter');
        $this->assertNotSame([], $this->errorsFor($field, 'Abcdefgh!'), 'needs a number');
        $this->assertNotSame([], $this->errorsFor($field, 'Abcdefg12'), 'needs a symbol');
        $this->assertNotSame([], $this->errorsFor($field, 'Ab1!'), 'is too short');
    }

    public function test_messages_use_the_field_label(): void
    {
        PasswordFormDefinition::$field = PasswordStrengthField::make('pw')->label('New password')->minLength(8)->requireNumbers();
        $component = Livewire::test(FormEngine::class, ['definitionClass' => PasswordFormDefinition::class])
            ->set('formData.pw', 'nodigitshere')
            ->call('submit');

        $this->assertSame('The New password field must contain at least one number.', $component->errors()->first('formData.pw'));
    }

    public function test_a_single_requirement_does_not_demand_the_others(): void
    {
        $field = PasswordStrengthField::make('pw')->minLength(6)->requireNumbers();

        $this->assertSame([], $this->errorsFor($field, 'lowercase1'));
        $this->assertNotSame([], $this->errorsFor($field, 'lowercase'));
    }

    public function test_the_checklist_lists_only_what_is_required_in_a_stable_order(): void
    {
        $this->assertSame(['length', 'mixedCase', 'symbols'], PasswordStrengthField::make('pw')->requireSymbols()->requireMixedCase()->getRequirementKeys());
        $this->assertSame(['length', 'numbers'], PasswordStrengthField::make('pw')->requireNumbers()->getRequirementKeys());
    }

    public function test_the_checklist_is_rendered_with_translated_labels(): void
    {
        PasswordFormDefinition::$field = PasswordStrengthField::make('pw')->minLength(10)->requireMixedCase()->requireNumbers();

        $html = Livewire::test(FormEngine::class, ['definitionClass' => PasswordFormDefinition::class])->html();

        $this->assertStringContainsString('arch-password-strength__requirements', $html);
        $this->assertStringContainsString('At least 10 characters', $html);
        $this->assertStringContainsString('Upper and lower case letters', $html);
        $this->assertStringContainsString('A number', $html);
        $this->assertStringNotContainsString('A symbol', $html);
    }

    public function test_uncompromised_rejects_a_password_found_in_a_breach(): void
    {
        $sha1 = strtoupper(sha1('Password123!'));
        Http::fake(['api.pwnedpasswords.com/*' => Http::response(substr($sha1, 5).":9999\r\nAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA:1", 200)]);

        $field = PasswordStrengthField::make('pw')->minLength(8)->uncompromised();

        $this->assertNotSame([], $this->errorsFor($field, 'Password123!'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.pwnedpasswords.com/range/'.substr($sha1, 0, 5)));
    }

    public function test_an_uncompromised_password_passes_the_breach_check(): void
    {
        Http::fake(['api.pwnedpasswords.com/*' => Http::response("AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA:1\r\n", 200)]);

        $this->assertSame([], $this->errorsFor(PasswordStrengthField::make('pw')->minLength(8)->uncompromised(), 'Tr0ub4dor&3-horse'));
    }
}

final class PasswordFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('pw')->structure([self::$field])->saveUsing(fn (array $data) => null)->build();
    }
}
