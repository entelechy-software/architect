<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\FileUpload;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class WizardFileUploadTest extends TestCase
{
    public function test_a_wizard_can_receive_file_uploads(): void
    {
        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));

        Livewire::test(WizardEngine::class, ['definitionClass' => UploadWizardDefinition::class])
            ->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5))
            ->call('submit')
            ->assertHasNoErrors();
    }
}

final class UploadWizardDefinition implements ProvidesWizardDefinition
{
    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('upload-wizard')
            ->step(id: 'one', label: 'One', structure: [TextField::make('name')])
            ->step(id: 'two', label: 'Two', structure: [FileUpload::make('doc')])
            ->saveUsing(fn (array $data) => null)
            ->build();
    }
}
