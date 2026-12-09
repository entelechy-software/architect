<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\TreeSelectField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Livewire\Livewire;

class TreeSelectFieldTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    public static function tree(): array
    {
        return [
            ['key' => 'eng', 'label' => 'Engineering', 'children' => [
                ['key' => 'web', 'label' => 'Web'],
                ['key' => 'api', 'label' => 'API'],
                ['key' => 'ops', 'label' => 'Ops', 'disabled' => true, 'children' => [['key' => 'sre', 'label' => 'SRE']]],
            ]],
            ['key' => 'sales', 'label' => 'Sales'],
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        TreeSelectDefinition::$saved = null;
    }

    private function passes(TreeSelectField $field, mixed $value): bool
    {
        return Validator::make(['team' => $value], ['team' => $field->getRules()])->passes();
    }

    public function test_single_value_contract_is_a_known_string(): void
    {
        $field = TreeSelectField::make('team')->tree(self::tree());
        $this->assertTrue($this->passes($field, 'web'));
        $this->assertFalse($this->passes($field, 'eng'));
        $this->assertFalse($this->passes($field, 'unknown'));
        $this->assertFalse($this->passes($field, ['web']));
        $this->assertTrue($this->passes($field->selectableBranches(), 'eng'));
    }

    public function test_multiple_values_must_match_the_selected_strategy(): void
    {
        $child = TreeSelectField::make('team')->tree(self::tree())->multiple();
        $this->assertTrue($this->passes($child, ['web', 'api', 'sre']));
        $this->assertFalse($this->passes($child, ['eng']));
        $this->assertFalse($this->passes($child, ['web', 'nope']));

        $parent = $child->selectionStrategy('parent');
        $this->assertTrue($this->passes($parent, ['eng', 'sales']));
        $this->assertFalse($this->passes($parent, ['eng', 'web']));
        $this->assertFalse($this->passes($parent, ['web', 'api', 'sre']));

        $all = $child->selectionStrategy('all');
        $this->assertTrue($this->passes($all, ['eng', 'web', 'api', 'ops', 'sre']));
        $this->assertFalse($this->passes($all, ['eng']));

        $this->expectException(InvalidArgumentException::class);
        $child->selectionStrategy('leaves');
    }

    public function test_locked_nodes_keep_their_mounted_state_and_unlocked_changes_are_saved(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => TreeSelectDefinition::class])
            ->assertSeeHtml('role="tree"')
            ->assertSeeHtml('aria-multiselectable="true"')
            ->assertSeeHtml('wire:ignore.children')
            ->set('formData.teams', ['web'])
            ->set('formData.lead', 'sre')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame(['web', 'sre'], TreeSelectDefinition::$saved['teams']);
        $this->assertSame('api', TreeSelectDefinition::$saved['lead']);
    }

    public function test_invalid_multiple_tree_values_report_an_error_on_the_tree(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => TreeSelectDefinition::class])
            ->set('formData.teams', [])->call('submit')->assertHasNoErrors()
            ->set('formData.teams', ['web', 'nope'])
            ->call('submit')->assertHasErrors(['formData.teams'])
            ->assertSeeHtml('aria-describedby="field-teams-error" aria-invalid="true" aria-required="true"');
    }
}

final class TreeSelectDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('tree-select')->structure([
            TreeSelectField::make('teams')->tree(TreeSelectFieldTest::tree())->multiple()->searchable()->required(),
            TreeSelectField::make('lead')->tree(TreeSelectFieldTest::tree()),
        ])->fill(['teams' => ['sre'], 'lead' => 'api'])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}
