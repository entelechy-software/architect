<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\PathChoiceField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use InvalidArgumentException;
use Livewire\Livewire;

class PathChoiceFieldTest extends TestCase
{
    /** @return array<int, array<string, mixed>> */
    public static function tree(): array
    {
        return [
            ['key' => 'uk', 'label' => 'United Kingdom', 'children' => [
                ['key' => 'england', 'label' => 'England', 'children' => [
                    ['key' => 'leeds', 'label' => 'Leeds', 'description' => 'West Yorkshire'],
                    ['key' => 'york', 'label' => 'York', 'disabled' => true],
                ]],
                ['key' => 'wales', 'label' => 'Wales', 'lazy' => true],
            ]],
            ['key' => 'closed', 'label' => 'Closed region', 'disabled' => true, 'children' => [['key' => 'x', 'label' => 'X']]],
        ];
    }

    private function field(): PathChoiceField
    {
        return PathChoiceField::make('place')->tree(self::tree())
            ->loadChildrenFrom('/places', fn (string $key, array $path): array => $key === 'wales' && $path === ['uk', 'wales']
                ? [['key' => 'cardiff', 'label' => 'Cardiff']] : []);
    }

    private function passes(PathChoiceField $field, mixed $value): bool
    {
        return Validator::make(['place' => $value], ['place' => $field->getRules()])->passes();
    }

    public function test_single_paths_are_walked_from_the_root_including_lazy_levels(): void
    {
        $field = $this->field();
        $this->assertTrue($this->passes($field, ['uk', 'england', 'leeds']));
        $this->assertTrue($this->passes($field, ['uk', 'wales', 'cardiff']));
        $this->assertTrue($this->passes($field, null));
        foreach ([['uk', 'england'], ['uk', 'england', 'york'], ['closed', 'x'], ['leeds'], ['uk', 'england', 'paris'], ['uk', 'wales'], 'uk', [['uk']], ['uk', ['england']]] as $invalid) {
            $this->assertFalse($this->passes($field, $invalid), json_encode($invalid));
        }
        $this->assertTrue($this->passes($field->selectableBranches(), ['uk', 'england']));
    }

    public function test_multiple_paths_are_unique_and_bounded(): void
    {
        $field = $this->field()->multiple()->maxPaths(2);
        $this->assertTrue($this->passes($field, [['uk', 'england', 'leeds'], ['uk', 'wales', 'cardiff']]));
        $this->assertFalse($this->passes($field, [['uk', 'england', 'leeds'], ['uk', 'england', 'leeds']]));
        $this->assertFalse($this->passes($field, [['uk', 'england', 'leeds'], ['uk', 'wales', 'cardiff'], ['uk', 'england', 'leeds']]));
        $this->assertFalse($this->passes($field, ['uk', 'england', 'leeds']));
    }

    public function test_labels_are_resolved_for_stored_and_lazy_paths(): void
    {
        $this->assertSame([
            '["uk","england","leeds"]' => ['United Kingdom', 'England', 'Leeds'],
            '["uk","wales","cardiff"]' => ['United Kingdom', 'Wales', 'Cardiff'],
        ], $this->field()->multiple()->getSelectedLabels([['uk', 'england', 'leeds'], ['uk', 'wales', 'cardiff'], ['nope']], fn () => null));
    }

    public function test_invalid_tree_configuration_fails_explicitly(): void
    {
        foreach ([[['key' => '', 'label' => 'Empty']], [['key' => 'a', 'label' => 'A'], ['key' => 'a', 'label' => 'Again']], [['key' => 'lazy', 'label' => 'Lazy', 'lazy' => true]]] as $tree) {
            try {
                PathChoiceField::make('x')->tree($tree)->getTree(fn () => null);
                $this->fail('Invalid tree accepted.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_form_engine_renders_and_validates_paths(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => PathChoiceDefinition::class])
            ->assertSeeHtml('x-data="architectPathChoice(')
            ->assertSeeHtml('role="group" aria-labelledby="field-place-label"')
            ->assertSee('Search Place')
            ->call('submit')->assertHasErrors(['formData.place'])
            ->set('formData.place', ['uk', 'england', 'york'])->call('submit')->assertHasErrors(['formData.place'])
            ->set('formData.place', ['uk', 'england', 'leeds'])->call('submit')->assertHasNoErrors();
    }
}

final class PathChoiceDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('path-choice')->structure([
            PathChoiceField::make('place')->tree(PathChoiceFieldTest::tree())->searchable()->required()
                ->loadChildrenFrom('/places', fn (): array => [['key' => 'cardiff', 'label' => 'Cardiff']]),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
