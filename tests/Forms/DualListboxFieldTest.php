<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\DualListboxField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Livewire\Livewire;

class DualListboxFieldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        DualListboxDefinition::$saved = null;
    }

    public function test_value_stays_an_ordered_array_of_known_distinct_keys(): void
    {
        $field = DualListboxField::make('roles')->options(['a' => 'A', 'b' => 'B']);
        $passes = fn (mixed $value): bool => Validator::make(['roles' => $value], ['roles' => $field->getRules()])->passes();
        $this->assertTrue($passes(['b', 'a']));
        $this->assertFalse($passes(['a', 'a']));
        $this->assertFalse($passes(['a', 'z']));
        $this->assertFalse($passes('a'));

        $this->expectException(InvalidArgumentException::class);
        $field->pageSize(0);
    }

    public function test_locked_options_keep_their_mounted_pane(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => DualListboxDefinition::class])
            ->assertSeeHtml('role="listbox" tabindex="0" aria-multiselectable="true"')
            ->assertSee('Add selected')
            ->assertSee('Search Available')
            ->set('formData.roles', ['editor', 'admin'])
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(['editor', 'owner'], DualListboxDefinition::$saved['roles']);
    }
}

final class DualListboxDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('dual-listbox')->structure([
            DualListboxField::make('roles')
                ->options(['editor' => 'Editor', 'admin' => 'Admin', 'owner' => 'Owner'])
                ->descriptions(['admin' => 'Full access'])
                ->disableOptions(['admin', 'owner'])
                ->pageSize(20),
        ])->fill(['roles' => ['owner']])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}
