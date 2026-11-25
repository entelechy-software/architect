<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class DisabledFieldRevertTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        RevertFormDefinition::$saved = null;
        RevertWizardDefinition::$saved = null;
    }

    public function test_a_disabled_field_is_saved_with_its_original_value_not_dropped(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => RevertFormDefinition::class])
            ->set('formData.name', 'Ada')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('ORIGINAL', RevertFormDefinition::$saved['locked'] ?? null);
        $this->assertSame('Ada', RevertFormDefinition::$saved['name'] ?? null);
    }

    public function test_a_client_edit_to_a_disabled_field_is_reverted_to_the_original_value(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => RevertFormDefinition::class])
            ->set('formData.locked', 'TAMPERED')
            ->set('formData.name', 'Ada')
            ->call('submit');

        $this->assertSame('ORIGINAL', RevertFormDefinition::$saved['locked'] ?? null);
    }

    public function test_a_disabled_field_is_rendered_inside_a_disabled_fieldset(): void
    {
        $component = Livewire::test(FormEngine::class, ['definitionClass' => RevertFormDefinition::class]);

        $component->assertSeeHtml('<fieldset disabled aria-disabled="true" data-disabled="true"');
        $this->assertSame(1, substr_count($component->html(), '<fieldset disabled'), 'only the disabled field is wrapped');
    }

    public function test_the_original_snapshot_cannot_be_rewritten_by_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(FormEngine::class, ['definitionClass' => RevertFormDefinition::class])
            ->set('originalFormData', ['locked' => 'TAMPERED']);
    }

    public function test_a_wizard_reverts_disabled_fields_and_is_not_dirty_until_edited(): void
    {
        $component = Livewire::test(WizardEngine::class, ['definitionClass' => RevertWizardDefinition::class]);

        $this->assertFalse($component->instance()->isDirty());

        $component->set('formData.locked', 'TAMPERED')->set('formData.name', 'Ada')->call('submit');

        $this->assertSame('ORIGINAL', RevertWizardDefinition::$saved['locked'] ?? null);
    }
}

final class RevertFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('revert')
            ->structure([
                TextField::make('name')->required(),
                TextField::make('locked')->required()->disabled(),
            ])
            ->fill(['locked' => 'ORIGINAL'])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}

final class RevertWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('revert-wizard')
            ->step(id: 'one', label: 'One', structure: [
                TextField::make('name')->required(),
                TextField::make('locked')->default('ORIGINAL')->disabled(),
            ])
            ->guardDirtyNavigation()
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
