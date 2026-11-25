<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class FormNativeValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
    }

    public function test_the_form_opts_out_of_browser_validation_so_server_errors_are_always_shown(): void
    {
        Livewire::test(FormEngine::class, ['definitionClass' => NativeValidationFormDefinition::class])
            ->assertSeeHtml('<form')
            ->assertSeeHtml('novalidate')
            ->call('submit')
            ->assertSee('The Full Name field is required.');
    }
}

final class NativeValidationFormDefinition implements ProvidesFormDefinition
{
    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('native')->structure([
            TextField::make('full_name')->label('Full Name')->required(),
        ])->saveUsing(fn (array $data) => null)->build();
    }
}
