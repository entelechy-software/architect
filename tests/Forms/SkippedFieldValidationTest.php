<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\CheckboxField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class SkippedFieldValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        SkippedFieldFormDefinition::$saved = null;
    }

    public function test_a_required_field_that_is_hidden_does_not_block_submit(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => SkippedFieldFormDefinition::class])
            ->set('formData.name', 'Ada')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertNotNull(SkippedFieldFormDefinition::$saved);
        $this->assertArrayNotHasKey('company', SkippedFieldFormDefinition::$saved);
    }

    public function test_the_same_field_is_required_once_it_is_visible(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => SkippedFieldFormDefinition::class])
            ->set('formData.name', 'Ada')
            ->set('formData.is_business', true)
            ->call('submit')
            ->assertHasErrors(['formData.company' => 'required']);
    }

    public function test_a_required_disabled_field_does_not_block_submit(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => SkippedFieldFormDefinition::class])
            ->set('formData.name', 'Ada')
            ->call('submit')
            ->assertHasNoErrors(['formData.locked_ref']);
    }

    public function test_visible_enabled_fields_are_still_validated(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => SkippedFieldFormDefinition::class])
            ->call('submit')
            ->assertHasErrors(['formData.name' => 'required']);
    }

    public function test_a_wizard_step_skips_hidden_required_fields(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => SkippedFieldWizardDefinition::class])
            ->set('formData.name', 'Ada')
            ->call('nextStep')
            ->assertHasNoErrors()
            ->assertSet('currentStepId', 'two');
    }
}

final class SkippedFieldWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('skipped-wizard')
            ->step(id: 'one', label: 'One', structure: [
                TextField::make('name')->required(),
                TextField::make('company')->required()->hidden(fn (callable $get) => true),
            ])
            ->step(id: 'two', label: 'Two', structure: [TextField::make('x')])
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}

final class SkippedFieldFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('skipped')->structure([
            TextField::make('name')->required(),
            CheckboxField::make('is_business'),
            TextField::make('company')->required()->hidden(fn (callable $get) => ! $get('is_business')),
            TextField::make('locked_ref')->required()->disabled(fn (callable $get) => true),
        ])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}
