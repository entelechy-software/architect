<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\Block;
use Entelechy\Architect\Forms\Fields\Builder;
use Entelechy\Architect\Forms\Fields\CheckboxList;
use Entelechy\Architect\Forms\Fields\DateTimePicker;
use Entelechy\Architect\Forms\Fields\TemplateEditorField;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

/**
 * Values interpolated into Alpine/JS attributes must be JSON-escaped. Blade's `{{ }}` only
 * HTML-escapes, and the browser decodes `&#039;` back to `'` before Alpine evaluates the attribute,
 * so a quote in an option label, block name or variable would otherwise end the JS string.
 */
class AttributeScriptEscapingTest extends TestCase
{
    private const HOSTILE = "x') || window.pwned || ('";

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    private function html(object $field): string
    {
        HostileFormDefinition::$field = $field;

        return Livewire::test(FormEngine::class, ['definitionClass' => HostileFormDefinition::class])->html();
    }

    private function assertQuoteIsEscaped(string $html): void
    {
        $this->assertStringContainsString('\u0027', $html, 'the quote must be emitted as a JSON escape');
        $this->assertSame(
            0,
            preg_match('/\s(?:x-[\w:.\-]+|@[\w:.\-]+|wire:click)="[^"]*x&#039;\)\s*\|\|\s*window/', $html),
            'a quote must not reach an Alpine/Livewire expression unescaped',
        );
    }

    public function test_searchable_checkbox_list_option_labels_are_escaped(): void
    {
        $this->assertQuoteIsEscaped($this->html(
            CheckboxList::make('opts')->searchable()->options(['a' => self::HOSTILE])
        ));
    }

    public function test_builder_and_block_names_are_escaped(): void
    {
        $this->assertQuoteIsEscaped($this->html(
            Builder::make('content')->blocks([Block::make(self::HOSTILE)->structure([TextField::make('t')])])
        ));
    }

    public function test_template_editor_variables_are_escaped(): void
    {
        $this->assertQuoteIsEscaped($this->html(
            TemplateEditorField::make('body')->availableVariables([self::HOSTILE])
        ));
    }

    public function test_field_names_used_as_wire_paths_are_escaped(): void
    {
        $this->assertQuoteIsEscaped($this->html(DateTimePicker::make(self::HOSTILE)));
    }
}

final class HostileFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('hostile')->structure([self::$field])->saveUsing(fn (array $data) => null)->build();
    }
}
