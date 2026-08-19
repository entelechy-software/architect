<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\AnnotationField;
use Entelechy\Architect\Forms\Fields\Block;
use Entelechy\Architect\Forms\Fields\BlockEditor;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\Repeater;
use Entelechy\Architect\Forms\Fields\TextareaField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

/**
 * Per-field integration tests for the "structural/nested" tier (Repeater,
 * Builder, BlockEditor, AnnotationField) — same approach as
 * Wave1FieldIntegrationTest/Wave2FieldIntegrationTest/Wave4FieldIntegrationTest:
 * prove the PHP half of the contract every hand-rolled Alpine component in
 * resources/js/components/architectForms.js relies on ($wire.set(wireField,
 * value) lands in formData and passes/fails validation exactly as the
 * field's getRules() promises). Client-side interaction itself (dragging
 * rows/sections, drawing annotations on an image) isn't exercised here —
 * that would require a real browser.
 */
class Wave5FieldIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    public function test_repeater_field_round_trips_an_array_of_rows(): void
    {
        $rows = [
            ['name' => 'Ada Lovelace', 'email' => 'ada@example.test'],
            ['name' => 'Alan Turing', 'email' => 'alan@example.test'],
        ];

        Livewire::test(FormEngine::class, ['definitionClass' => RepeaterFormDefinition::class])
            ->set('formData.contacts', $rows)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($rows, RepeaterFormDefinition::$savedData['contacts']);
    }

    public function test_builder_field_round_trips_heterogeneous_blocks(): void
    {
        $blocks = [
            ['__type' => 'paragraph', 'text' => 'Hello world'],
            ['__type' => 'image', 'url' => 'https://picsum.photos/400/300'],
        ];

        Livewire::test(FormEngine::class, ['definitionClass' => BuilderFormDefinition::class])
            ->set('formData.content', $blocks)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($blocks, BuilderFormDefinition::$savedData['content']);
    }

    public function test_block_editor_field_round_trips_reordered_sections(): void
    {
        $sections = [
            ['__type' => 'heading', 'text' => 'Introduction'],
            ['__type' => 'paragraph', 'text' => 'Body copy.'],
        ];

        Livewire::test(FormEngine::class, ['definitionClass' => BlockEditorFormDefinition::class])
            ->set('formData.layout', $sections)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($sections, BlockEditorFormDefinition::$savedData['layout']);
    }

    public function test_annotation_field_round_trips_point_and_box_annotations(): void
    {
        $annotations = [
            ['type' => 'point', 'coordinates' => [10.5, 20.25], 'label' => 'Entrance'],
            ['type' => 'box', 'coordinates' => [30.5, 40.25, 15.75, 10.5], 'label' => 'Sign'],
        ];

        Livewire::test(FormEngine::class, ['definitionClass' => AnnotationFormDefinition::class])
            ->set('formData.markers', $annotations)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame($annotations, AnnotationFormDefinition::$savedData['markers']);
    }
}

final class RepeaterFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $savedData = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('wave5-repeater')
            ->structure([
                Repeater::make('contacts')
                    ->structure([TextField::make('name'), TextField::make('email')]),
            ])
            ->saveUsing(function (array $data) {
                self::$savedData = $data;
            })
            ->build();
    }
}

final class BuilderFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $savedData = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('wave5-builder')
            ->structure([
                Builder::make('content')
                    ->blocks([
                        Block::make('paragraph')->structure([TextareaField::make('text')]),
                        Block::make('image')->structure([TextField::make('url')]),
                    ]),
            ])
            ->saveUsing(function (array $data) {
                self::$savedData = $data;
            })
            ->build();
    }
}

final class BlockEditorFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $savedData = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('wave5-block-editor')
            ->structure([
                BlockEditor::make('layout')
                    ->blocks([
                        Block::make('heading')->structure([TextField::make('text')]),
                        Block::make('paragraph')->structure([TextareaField::make('text')]),
                    ]),
            ])
            ->saveUsing(function (array $data) {
                self::$savedData = $data;
            })
            ->build();
    }
}

final class AnnotationFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed> */
    public static array $savedData = [];

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('wave5-annotation')
            ->structure([
                AnnotationField::make('markers')->imageUrl('https://picsum.photos/800/450'),
            ])
            ->saveUsing(function (array $data) {
                self::$savedData = $data;
            })
            ->build();
    }
}
