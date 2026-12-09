<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\DualListboxField;
use Entelechy\Architect\Forms\Fields\MentionTextField;
use Entelechy\Architect\Forms\Fields\PathChoiceField;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Forms\Fields\SuggestTextField;
use Entelechy\Architect\Forms\Fields\TreeSelectField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Illuminate\View\ViewException;
use Livewire\Livewire;

/**
 * Phase 3 controls in real forms: repeater rows, conditional visibility and requirement, disabled and read-only
 * state, server validation of nested values, and hydration of values the server changes.
 */
class Phase3FormStateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        Phase3FormDefinition::$saved = null;
    }

    public function test_row_controls_render_and_nested_values_are_validated(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => Phase3FormDefinition::class])
            ->assertSeeHtml('x-data="architectSuggestText(')
            ->assertSeeHtml('x-modelable="value" x-model="row[&#039;city&#039;]"')
            ->assertSeeHtml('aria-label="Note"')
            ->assertSeeHtml('<option value="web">— Web</option>');

        $form->set('formData.mode', 'basic')
            ->set('formData.stops', [['city' => 'Leeds', 'note' => '@[Bad](u9)', 'team' => 'web', 'roles' => ['a']]])
            ->call('submit')->assertHasErrors(['formData.stops.0.note'])
            ->set('formData.stops', [['city' => 'Leeds', 'note' => '@[Ada](u1)', 'team' => 'eng', 'roles' => ['a']]])
            ->call('submit')->assertHasErrors(['formData.stops.0.team'])
            ->set('formData.stops', [['city' => 'Unlisted town', 'note' => 'Hi @[Ada](u1)', 'team' => 'web', 'roles' => ['a', 'b']]])
            ->call('submit')->assertHasNoErrors();

        $this->assertSame('Unlisted town', Phase3FormDefinition::$saved['stops'][0]['city']);
        $this->assertSame('Hi @[Ada](u1)', Phase3FormDefinition::$saved['stops'][0]['note']);
    }

    public function test_conditional_disabled_and_read_only_state_is_server_authoritative(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => Phase3FormDefinition::class])
            ->set('formData.mode', 'advanced')
            ->call('submit')->assertHasErrors(['formData.place'])
            ->set('formData.place', ['uk', 'leeds'])
            ->set('formData.locked', ['b'])
            ->set('formData.reference', 'TAMPERED')
            ->call('submit')->assertHasNoErrors();

        $this->assertSame(['uk', 'leeds'], Phase3FormDefinition::$saved['place']);
        $this->assertSame(['a'], Phase3FormDefinition::$saved['locked']);
        $this->assertSame('REF-1', Phase3FormDefinition::$saved['reference']);

        Livewire::test(FormEngine::class, ['definitionClass' => Phase3FormDefinition::class])
            ->set('formData.mode', 'basic')
            ->set('formData.place', ['nowhere'])
            ->call('submit')->assertHasNoErrors();
        $this->assertArrayNotHasKey('place', Phase3FormDefinition::$saved);
    }

    public function test_server_changes_reach_entangled_controls_through_hydration(): void
    {
        $form = Livewire::test(FormEngine::class, ['definitionClass' => Phase3FormDefinition::class]);
        $form->set('formData.headline', 'Server value')->assertSet('formData.headline', 'Server value')
            ->assertSeeHtml("value: \$wire.entangle('formData.headline')");
    }

    public function test_complex_multi_value_pickers_are_rejected_inside_rows_with_a_clear_message(): void
    {
        $this->expectException(ViewException::class);
        $this->expectExceptionMessage("PathChoiceField 'route' cannot be used inside repeater or builder rows");
        Livewire::test(FormEngine::class, ['definitionClass' => Phase3UnsupportedRowDefinition::class]);
    }
}

final class Phase3FormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        $tree = [['key' => 'eng', 'label' => 'Engineering', 'children' => [['key' => 'web', 'label' => 'Web']]]];

        return FormBuilder::make('phase-3-state')->structure([
            SelectField::make('mode')->options(['basic' => 'Basic', 'advanced' => 'Advanced']),
            SuggestTextField::make('headline')->suggestions(['Launch', 'Review']),
            PathChoiceField::make('place')->tree([['key' => 'uk', 'label' => 'UK', 'children' => [['key' => 'leeds', 'label' => 'Leeds']]]])
                ->visible(fn ($get) => $get('mode') === 'advanced')->required(),
            DualListboxField::make('locked')->options(['a' => 'A', 'b' => 'B'])->disabled(),
            SuggestTextField::make('reference')->readOnly(),
            Repeater::make('stops')->structure([
                SuggestTextField::make('city')->suggestions(['Leeds', 'York'])->required(),
                MentionTextField::make('note')->label('Note')->mentions('@', ['u1' => 'Ada']),
                TreeSelectField::make('team')->tree($tree),
                DualListboxField::make('roles')->options(['a' => 'A', 'b' => 'B']),
            ]),
        ])->fill(['locked' => ['a'], 'reference' => 'REF-1'])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}

final class Phase3UnsupportedRowDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('phase-3-unsupported')->structure([
            Repeater::make('legs')->structure([
                PathChoiceField::make('route')->tree([['key' => 'a', 'label' => 'A']]),
            ]),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
