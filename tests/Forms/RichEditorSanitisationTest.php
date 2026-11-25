<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\RichEditor;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class RichEditorSanitisationTest extends TestCase
{
    private const HOSTILE = '<p onclick="x()">Hi</p><script>alert(1)</script><a href="javascript:alert(1)">go</a><img src=x onerror=alert(1)>';

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        EditorFormDefinition::$saved = null;
        EditorWizardDefinition::$saved = null;
    }

    public function test_a_forms_rich_text_is_sanitised_before_it_is_saved(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => EditorFormDefinition::class])
            ->set('formData.body', self::HOSTILE)
            ->set('formData.title', '<b>plain fields are left alone</b>')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame('<p>Hi</p><a>go</a><img src="x">', EditorFormDefinition::$saved['body'] ?? null);
        $this->assertSame('<b>plain fields are left alone</b>', EditorFormDefinition::$saved['title'] ?? null);
    }

    public function test_the_sanitised_value_is_written_back_so_it_is_what_the_browser_sees(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => EditorFormDefinition::class])
            ->set('formData.body', self::HOSTILE)
            ->call('submit')
            ->assertSet('formData.body', '<p>Hi</p><a>go</a><img src="x">');
    }

    public function test_legitimate_editor_output_round_trips_unchanged(): void
    {
        $html = '<h2>T</h2><p>a <strong>b</strong> <a href="https://x.test">c</a></p>';

        Livewire::test(FormEngine::class, ['definitionClass' => EditorFormDefinition::class])
            ->set('formData.body', $html)
            ->call('submit');

        $this->assertSame($html, EditorFormDefinition::$saved['body'] ?? null);
    }

    public function test_a_wizard_sanitises_rich_text_too(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => EditorWizardDefinition::class])
            ->set('formData.body', self::HOSTILE)
            ->call('submit');

        $this->assertSame('<p>Hi</p><a>go</a><img src="x">', EditorWizardDefinition::$saved['body'] ?? null);
    }
}

final class EditorFormDefinition implements ProvidesFormDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('editor')->structure([
            TextField::make('title'),
            RichEditor::make('body'),
        ])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}

final class EditorWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('editor-wizard')
            ->step(id: 'one', label: 'One', structure: [RichEditor::make('body')])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
