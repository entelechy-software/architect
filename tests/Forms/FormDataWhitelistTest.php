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

class FormDataWhitelistTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        WhitelistFormDefinition::$saved = [];
        WhitelistWizardDefinition::$saved = [];
    }

    public function test_keys_the_client_adds_never_reach_the_save_callback(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => WhitelistFormDefinition::class])
            ->set('formData.name', 'Ann')
            ->set('formData.is_admin', true)
            ->set('formData.nested.deeper', 'x')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertArrayNotHasKey('is_admin', WhitelistFormDefinition::$saved);
        $this->assertArrayNotHasKey('nested', WhitelistFormDefinition::$saved);
        $this->assertSame('Ann', WhitelistFormDefinition::$saved['name']);
    }

    public function test_keys_seeded_by_the_server_through_fill_are_still_saved(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => WhitelistFormDefinition::class])
            ->set('formData.name', 'Ann')
            ->call('submit');

        $this->assertSame(42, WhitelistFormDefinition::$saved['record_id']);
    }

    public function test_the_trusted_key_list_cannot_be_extended_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(FormEngine::class, ['definitionClass' => WhitelistFormDefinition::class])
            ->set('seededKeys', ['name', 'is_admin']);
    }

    public function test_wizard_keeps_answers_from_every_step_and_drops_added_keys(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => WhitelistWizardDefinition::class])
            ->set('formData.first_name', 'Ada')
            ->set('formData.is_admin', true)
            ->call('nextStep')
            ->assertSet('currentStepId', 'second')
            ->set('formData.nickname', 'Countess')
            ->call('submit');

        $this->assertSame('Ada', WhitelistWizardDefinition::$saved['first_name']);
        $this->assertSame('Countess', WhitelistWizardDefinition::$saved['nickname']);
        $this->assertArrayNotHasKey('is_admin', WhitelistWizardDefinition::$saved);
    }

    public function test_wizard_trusted_key_list_is_locked(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(WizardEngine::class, ['definitionClass' => WhitelistWizardDefinition::class])
            ->set('seededKeys', ['is_admin']);
    }
}

final class WhitelistFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $saved = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('whitelist-form')
            ->structure([TextField::make('name')])
            ->fill(['record_id' => 42])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}

final class WhitelistWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed> */
    public static array $saved = [];

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('whitelist-wizard')
            ->step(id: 'first', label: 'First', structure: [TextField::make('first_name')->required()])
            ->step(id: 'second', label: 'Second', structure: [TextField::make('nickname')])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
