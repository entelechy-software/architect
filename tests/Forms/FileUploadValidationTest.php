<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\FileUpload;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class FileUploadValidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        Storage::fake('local');
    }

    public function test_a_single_upload_keeps_size_and_type_rules_on_the_field(): void
    {
        $rules = FileUpload::make('cv')->accept('.pdf, .DOCX')->maxSize(100)->getRules();

        $this->assertContains('file', $rules);
        $this->assertContains('max:100', $rules);
        $this->assertContains('mimes:pdf,DOCX', $rules);
        $this->assertSame([], FileUpload::make('cv')->getItemRules());
    }

    public function test_a_multiple_upload_moves_size_and_type_rules_to_each_file(): void
    {
        $field = FileUpload::make('docs')->multiple()->accept('.pdf')->maxSize(100);

        $this->assertContains('array', $field->getRules());
        $this->assertNotContains('max:100', $field->getRules());
        $this->assertNotContains('mimes:pdf', $field->getRules());
        $this->assertSame(['file', 'max:100', 'mimes:pdf'], $field->getItemRules());
    }

    public function test_mime_type_tokens_use_the_mimetypes_rule_instead_of_mimes(): void
    {
        $rules = FileUpload::make('photo')->accept('image/*, .svg')->getRules();

        $this->assertContains('mimes:svg', $rules);
        $this->assertContains('mimetypes:image/*', $rules);
        $this->assertNotContains('mimes:image/*', $rules);
    }

    /** @param  array<int, UploadedFile>  $files */
    private function submitMultiple(array $files): array
    {
        UploadDefinition::$field = FileUpload::make('docs')->multiple()->accept('.pdf')->maxSize(50);

        $component = Livewire::test(FormEngine::class, ['definitionClass' => UploadDefinition::class])
            ->set('formData.docs', $files)
            ->call('submit');

        return array_keys($component->errors()->toArray());
    }

    public function test_a_failing_file_is_reported_under_the_field(): void
    {
        UploadDefinition::$field = FileUpload::make('docs')->label('Documents')->multiple()->maxSize(50);

        Livewire::test(FormEngine::class, ['definitionClass' => UploadDefinition::class])
            ->set('formData.docs', [UploadedFile::fake()->create('a.pdf', 10), UploadedFile::fake()->create('b.pdf', 500)])
            ->call('submit')
            ->assertSeeHtml('<li>The Documents (file 2) field must not be greater than 50 kilobytes.</li>');
    }

    public function test_the_dropzone_renders_drop_handling_progress_and_a_file_list(): void
    {
        UploadDefinition::$field = FileUpload::make('docs')->multiple()->accept('.pdf')->maxSize(2048);

        $html = Livewire::test(FormEngine::class, ['definitionClass' => UploadDefinition::class])->html();

        $this->assertStringContainsString('architectFileUpload({', $html);
        $this->assertStringContainsString('x-on:drop.prevent="onDrop($event)"', $html);
        $this->assertStringContainsString('role="progressbar"', $html);
        $this->assertStringContainsString('arch-file-upload__list', $html);
        $this->assertStringContainsString('Up to 2 MB per file', $html);
        $this->assertStringContainsString('maxSizeKb: 2048', $html);
        $this->assertStringContainsString('multiple: true', $html);
        $this->assertStringNotContainsString('wire:model="formData.docs"', $html, 'uploads go through $wire.$upload, not a wire:model input');
    }

    public function test_each_file_in_a_multiple_upload_is_validated(): void
    {
        $ok = UploadedFile::fake()->create('a.pdf', 10, 'application/pdf');
        $tooBig = UploadedFile::fake()->create('b.pdf', 500, 'application/pdf');
        $wrongType = UploadedFile::fake()->create('c.exe', 10, 'application/octet-stream');

        $this->assertSame([], $this->submitMultiple([$ok, UploadedFile::fake()->create('d.pdf', 20, 'application/pdf')]));
        $this->assertSame(['formData.docs.1'], $this->submitMultiple([$ok, $tooBig]));
        $this->assertSame(['formData.docs.0'], $this->submitMultiple([$wrongType, $ok]));
    }
}

final class UploadDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('upload')->structure([self::$field])->saveUsing(fn (array $data) => null)->build();
    }
}
