<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesWizardDefinition;
use Entelechy\Architect\Forms\Fields\FileUpload;
use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Livewire\WizardEngine;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class FileUploadStorageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        Storage::fake('public');
        Storage::fake('archive');
        StorageFormDefinition::$saved = null;
        StorageFormDefinition::$after = null;
        StorageWizardDefinition::$saved = null;
    }

    private function engine(FileUpload $field)
    {
        StorageFormDefinition::$field = $field;

        return Livewire::test(FormEngine::class, ['definitionClass' => StorageFormDefinition::class]);
    }

    public function test_without_store_to_save_using_still_gets_the_temporary_upload(): void
    {
        $this->engine(FileUpload::make('doc'))->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5))->call('submit');

        $this->assertInstanceOf(UploadedFile::class, StorageFormDefinition::$saved['doc']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_store_to_puts_the_file_on_the_disk_and_passes_the_path_to_save_using(): void
    {
        $this->engine(FileUpload::make('doc')->storeTo('/contracts/'))->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5))->call('submit');

        $path = StorageFormDefinition::$saved['doc'];
        $this->assertIsString($path);
        $this->assertStringStartsWith('contracts/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_disk_selects_where_files_are_stored(): void
    {
        $this->engine(FileUpload::make('doc')->disk('archive')->storeTo('x'))->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5))->call('submit');

        Storage::disk('archive')->assertExists(StorageFormDefinition::$saved['doc']);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_multiple_field_saves_a_list_of_paths(): void
    {
        $this->engine(FileUpload::make('docs')->multiple()->storeTo('batch'))
            ->set('formData.docs', [UploadedFile::fake()->create('a.pdf', 5), UploadedFile::fake()->create('b.pdf', 5)])
            ->call('submit');

        $paths = StorageFormDefinition::$saved['docs'];
        $this->assertCount(2, $paths);
        foreach ($paths as $path) {
            Storage::disk('public')->assertExists($path);
        }
    }

    public function test_the_component_keeps_its_uploads_so_a_failed_save_can_be_retried(): void
    {
        $component = $this->engine(FileUpload::make('doc')->storeTo('x'))->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5));
        $component->call('submit')->assertHasNoErrors();
        $component->call('submit')->assertHasNoErrors();

        $this->assertIsString(StorageFormDefinition::$saved['doc']);
    }

    public function test_after_save_hooks_see_the_stored_paths_too(): void
    {
        $this->engine(FileUpload::make('doc')->storeTo('x'))->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5))->call('submit');

        $this->assertIsString(StorageFormDefinition::$after['doc']);
    }

    public function test_nothing_is_stored_when_validation_fails(): void
    {
        $this->engine(FileUpload::make('doc')->storeTo('x')->maxSize(1))->set('formData.doc', UploadedFile::fake()->create('big.pdf', 500))->call('submit')->assertHasErrors(['formData.doc']);

        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_a_wizard_stores_uploads_from_any_step_on_submit(): void
    {
        Livewire::test(WizardEngine::class, ['definitionClass' => StorageWizardDefinition::class])
            ->set('formData.doc', UploadedFile::fake()->create('a.pdf', 5))
            ->call('submit');

        Storage::disk('public')->assertExists(StorageWizardDefinition::$saved['doc']);
    }

    public function test_max_and_min_files_limit_how_many_a_multiple_field_accepts(): void
    {
        $field = FileUpload::make('docs')->multiple()->maxFiles(2)->minFiles(1);

        $this->assertContains('max:2', $field->getRules());
        $this->assertContains('min:1', $field->getRules());
        $this->assertSame(2, $field->getMaxFiles());
        $this->assertSame(1, $field->getMinFiles());

        $file = fn () => UploadedFile::fake()->create('a.pdf', 5);
        $this->engine($field)->set('formData.docs', [$file(), $file(), $file()])->call('submit')->assertHasErrors(['formData.docs' => 'max']);
        $this->engine($field)->set('formData.docs', [$file(), $file()])->call('submit')->assertHasNoErrors();
        $this->engine($field)->set('formData.docs', [])->call('submit')->assertHasErrors(['formData.docs' => 'min']);
    }

    public function test_the_dropzone_is_told_about_the_file_limit(): void
    {
        $html = $this->engine(FileUpload::make('docs')->multiple()->maxFiles(3))->html();

        $this->assertStringContainsString('maxFiles: 3', $html);
        $this->assertStringContainsString('Up to 3 files', $html);
    }
}

final class StorageFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    /** @var array<string, mixed>|null */
    public static ?array $after = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('storage')
            ->structure([self::$field, TextField::make('note')])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->afterSave(function (array $data): void {
                self::$after = $data;
            })
            ->build();
    }
}

final class StorageWizardDefinition implements ProvidesWizardDefinition
{
    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectWizardDefinition
    {
        return WizardBuilder::make('storage-wizard')
            ->step(id: 'one', label: 'One', structure: [TextField::make('name')])
            ->step(id: 'two', label: 'Two', structure: [FileUpload::make('doc')->storeTo('wiz')])
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
