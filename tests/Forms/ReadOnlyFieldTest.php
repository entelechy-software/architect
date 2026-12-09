<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class ReadOnlyFieldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        ReadOnlyFormDefinition::$saved = null;
    }

    public function test_read_only_fields_render_readable_and_revert_tampering_without_blocking_submission(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => ReadOnlyFormDefinition::class])
            ->assertSeeHtml('data-readonly="true"')
            ->assertSeeHtml('x-data="architectReadOnly"')
            ->assertDontSeeHtml('<fieldset disabled')
            ->set('formData.reference', 'TAMPERED')
            ->set('formData.plan', 'b')
            ->set('formData.name', 'Ada')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(['name' => 'Ada', 'reference' => 'REF-1', 'plan' => 'a', 'conditional' => null], ReadOnlyFormDefinition::$saved);
    }

    public function test_read_only_can_depend_on_other_values(): void
    {
        $field = TextField::make('conditional')->readOnly(fn ($get) => $get('name') === 'locked');
        $this->assertTrue($field->isReadOnly(fn () => 'locked'));
        $this->assertFalse($field->isReadOnly(fn () => 'open'));
        $this->assertFalse(TextField::make('plain')->isReadOnly(fn () => null));
    }
}

final class ReadOnlyFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('read-only')
            ->structure([
                TextField::make('name')->required(),
                TextField::make('reference')->required()->maxLength(3)->readOnly(),
                SelectField::make('plan')->options(['a' => 'A', 'b' => 'B'])->readOnly(),
                TextField::make('conditional')->readOnly(fn ($get) => $get('name') === 'Ada'),
            ])
            ->fill(['reference' => 'REF-1', 'plan' => 'a'])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
