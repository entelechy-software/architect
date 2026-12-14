<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Fields\Toggle;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Cache;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

class FormEngineContextTest extends TestCase
{
    public function test_the_host_context_reaches_the_definition(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => ContextFormDefinition::class, 'context' => ['record' => 12, 'title' => 'Edit 12']])
            ->assertSet('formData.title', 'Edit 12')
            ->set('formData.title', 'Renamed')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertSame([12, 'Renamed'], Cache::get('context-form-saved'));
    }

    public function test_a_form_without_a_context_still_works(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => ContextFormDefinition::class])
            ->assertSet('formData.title', 'New');
    }

    public function test_a_text_field_can_mask_what_is_typed_and_ask_for_a_numeric_keyboard(): void
    {
        $html = Livewire::test(FormEngine::class, ['definitionClass' => PinFormDefinition::class])->html();

        $this->assertStringContainsString('type="password"', $html);
        $this->assertStringContainsString('inputmode="numeric"', $html);
        $this->assertStringContainsString('autocomplete="off"', $html);
    }

    public function test_a_toggle_updates_the_server_at_once_so_fields_that_depend_on_it_can_show(): void
    {
        $html = Livewire::test(FormEngine::class, ['definitionClass' => ToggleDependentFormDefinition::class])->html();

        $this->assertStringContainsString('.live }', $html);
    }

    public function test_the_input_type_and_mode_are_validated(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        TextField::make('x')->inputType('file');
    }

    public function test_the_context_cannot_be_changed_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(FormEngine::class, ['definitionClass' => ContextFormDefinition::class, 'context' => ['record' => 12]])
            ->set('context', ['record' => 13]);
    }
}

final class ContextFormDefinition implements ProvidesFormDefinition
{
    /** @param  array<string, mixed>  $context */
    public static function definition(array $context = []): ArchitectFormDefinition
    {
        $record = $context['record'] ?? null;

        return FormBuilder::make('context-form')
            ->structure([TextField::make('title')->label('Title')->required()->default($context['title'] ?? 'New')])
            ->saveUsing(function (array $data) use ($record): void {
                Cache::put('context-form-saved', [$record, $data['title']]);
            })
            ->build();
    }
}

final class PinFormDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('pin-form')
            ->structure([TextField::make('pin')->label('PIN')->inputType('password')->inputMode('numeric')->maxLength(6)])
            ->build();
    }
}

final class ToggleDependentFormDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('toggle-dependent')
            ->structure([
                Toggle::make('all_day')->label('All day'),
                TextField::make('date')->label('Date')->hidden(fn ($get) => ! $get('all_day')),
            ])
            ->build();
    }
}
