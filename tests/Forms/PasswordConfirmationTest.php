<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\PasswordStrengthField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class PasswordConfirmationTest extends TestCase
{
    private const GOOD = 'Abcdefghijkl1!x';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        ConfirmFormDefinition::$saved = null;
    }

    public function test_a_matching_confirmation_passes_and_is_passed_to_save(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => ConfirmFormDefinition::class])
            ->set('formData.password', self::GOOD)
            ->set('formData.password_confirmation', self::GOOD)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(self::GOOD, ConfirmFormDefinition::$saved['password'] ?? null);
    }

    public function test_a_different_or_missing_confirmation_is_rejected(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => ConfirmFormDefinition::class])
            ->set('formData.password', self::GOOD)
            ->set('formData.password_confirmation', 'something else entirely')
            ->call('submit')
            ->assertHasErrors(['formData.password' => 'confirmed']);

        Livewire::test(FormEngine::class, ['definitionClass' => ConfirmFormDefinition::class])
            ->set('formData.password', self::GOOD)
            ->call('submit')
            ->assertHasErrors(['formData.password' => 'confirmed']);
    }

    public function test_the_confirmation_key_is_seeded_so_unrelated_extra_keys_are_still_dropped(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => ConfirmFormDefinition::class])
            ->assertSet('seededKeys', ['password', 'password_confirmation'])
            ->set('formData.password', self::GOOD)
            ->set('formData.password_confirmation', self::GOOD)
            ->set('formData.is_admin', true)
            ->call('submit');

        $this->assertArrayNotHasKey('is_admin', ConfirmFormDefinition::$saved ?? []);
    }

    public function test_a_wizard_step_validates_the_confirmation_too(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => ConfirmWizardDefinition::class])
            ->set('formData.password', self::GOOD)
            ->set('formData.password_confirmation', self::GOOD)
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('currentStepId', 'two');
    }

    public function test_a_permission_denied_password_does_not_expose_its_confirmation(): void
    {
        $this->app->bind(PermissionResolver::class, fn () => new class implements PermissionResolver
        {
            public function can(?Authenticatable $user, string $node): bool
            {
                return false;
            }

            public function canOnRecord(?Authenticatable $user, string $action, mixed $record): bool
            {
                return true;
            }
        });

        Livewire::test(FormEngine::class, ['definitionClass' => GuardedConfirmFormDefinition::class])
            ->assertSet('formData', ['name' => null])
            ->set('formData.password_confirmation', 'x')
            ->call('submit');

        $this->assertSame(['name' => null], GuardedConfirmFormDefinition::$saved);
    }
}

final class ConfirmFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('confirm')->structure([
            PasswordStrengthField::make('password')->requireConfirmation(),
        ])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}

final class GuardedConfirmFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('guarded')->structure([
            PasswordStrengthField::make('password')->requireConfirmation()->permission('secrets.manage'),
            TextField::make('name'),
        ])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}

final class ConfirmWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('confirm-wizard')
            ->step(id: 'one', label: 'One', structure: [PasswordStrengthField::make('password')->requireConfirmation()])
            ->step(id: 'two', label: 'Two', structure: [PasswordStrengthField::make('other')])
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}
