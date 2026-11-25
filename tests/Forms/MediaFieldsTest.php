<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Forms\Fields\AvatarUploadField;
use Entelechy\Architect\Forms\Fields\CameraCaptureField;
use Entelechy\Architect\Forms\Fields\ImageCropField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Support\Maturity;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

class MediaFieldsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        Storage::fake('public');
        MediaFormDefinition::$saved = null;
    }

    private function engine(object ...$fields)
    {
        MediaFormDefinition::$fields = $fields;

        return Livewire::test(FormEngine::class, ['definitionClass' => MediaFormDefinition::class]);
    }

    public function test_avatar_is_single_image_only_with_a_default_size(): void
    {
        $field = AvatarUploadField::make('avatar');

        $this->assertFalse($field->isMultiple());
        $this->assertSame(96, $field->getSize());
        $this->assertSame(160, $field->size(160)->getSize());
        $this->assertStringContainsString('image/png', (string) $field->getAccept());
        $this->assertContains('image', $field->getRules());
        $this->assertFalse($field->multiple()->isMultiple(), 'an avatar can never be multiple');
    }

    public function test_avatar_rejects_non_images_and_stores_images(): void
    {
        $this->engine(AvatarUploadField::make('avatar')->storeTo('avatars'))
            ->set('formData.avatar', UploadedFile::fake()->create('notes.txt', 5, 'text/plain'))
            ->call('submit')
            ->assertHasErrors(['formData.avatar']);
        $this->assertNull(MediaFormDefinition::$saved);

        $this->engine(AvatarUploadField::make('avatar')->storeTo('avatars'))
            ->set('formData.avatar', UploadedFile::fake()->image('me.png', 64, 64))
            ->call('submit')
            ->assertHasNoErrors();

        Storage::disk('public')->assertExists(MediaFormDefinition::$saved['avatar']);
    }

    public function test_crop_ratio_accepts_strings_and_numbers_and_rejects_nonsense(): void
    {
        $this->assertEqualsWithDelta(16 / 9, ImageCropField::make('c')->aspectRatio('16:9')->getRatio(), 0.0001);
        $this->assertEqualsWithDelta(1.5, ImageCropField::make('c')->aspectRatio(1.5)->getRatio(), 0.0001);
        $this->assertSame(1.0, ImageCropField::make('c')->getRatio());

        $this->expectException(\InvalidArgumentException::class);
        ImageCropField::make('c')->aspectRatio('0:4');
    }

    public function test_crop_output_height_follows_the_ratio(): void
    {
        $field = ImageCropField::make('c')->aspectRatio('2:1')->outputWidth(800);

        $this->assertSame(800, $field->getOutputWidth());
        $this->assertSame(400, $field->getOutputHeight());
        $this->assertTrue($field->circular()->isCircular());
        $this->assertFalse(ImageCropField::make('c')->isCircular());
    }

    public function test_output_format_and_quality_are_validated(): void
    {
        $field = ImageCropField::make('c');
        $this->assertSame('image/jpeg', $field->getMimeType());
        $this->assertSame('image/png', $field->format('png')->getMimeType());
        $this->assertSame('image/webp', CameraCaptureField::make('p')->format('webp')->getMimeType());
        $this->assertGreaterThan(0, $field->quality(5.0)->getQuality());
        $this->assertLessThanOrEqual(1.0, $field->quality(5.0)->getQuality());

        $this->expectException(\InvalidArgumentException::class);
        $field->format('bmp');
    }

    public function test_camera_options(): void
    {
        $field = CameraCaptureField::make('photo');

        $this->assertSame('user', $field->getFacingMode());
        $this->assertSame('environment', $field->facingMode('environment')->getFacingMode());
        $this->assertSame(1280, $field->getMaxWidth());
        $this->assertSame(640, $field->maxWidth(640)->getMaxWidth());
        $this->assertFalse($field->isMultiple());

        $this->expectException(\InvalidArgumentException::class);
        $field->facingMode('rear');
    }

    public function test_camera_and_crop_store_uploaded_images(): void
    {
        $this->engine(
            ImageCropField::make('crop')->storeTo('crops'),
            CameraCaptureField::make('photo')->storeTo('photos'),
        )
            ->set('formData.crop', UploadedFile::fake()->image('c.jpg', 32, 32))
            ->set('formData.photo', UploadedFile::fake()->image('p.jpg', 32, 32))
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertStringStartsWith('crops/', MediaFormDefinition::$saved['crop']);
        $this->assertStringStartsWith('photos/', MediaFormDefinition::$saved['photo']);
    }

    public function test_all_three_render_with_their_alpine_components(): void
    {
        $html = $this->engine(
            AvatarUploadField::make('avatar')->label('Avatar'),
            ImageCropField::make('crop')->label('Crop')->circular(),
            CameraCaptureField::make('photo')->label('Photo'),
        )->html();

        $this->assertStringContainsString('arch-avatar-upload', $html);
        $this->assertStringContainsString('architectImageCrop', $html);
        $this->assertStringContainsString('architectCameraCapture', $html);
        $this->assertStringContainsString('formData.photo', $html);
    }

    public function test_the_controls_are_registered_as_beta(): void
    {
        $registry = $this->app->make(ControlRegistry::class);

        foreach (['avatar-upload', 'image-crop', 'camera-capture'] as $key) {
            $entry = $registry->get($key);
            $this->assertNotNull($entry, $key);
            $this->assertSame('File & Media', $entry->category());
            $this->assertSame(Maturity::Beta, $entry->maturity());
        }
    }
}

final class MediaFormDefinition implements ProvidesFormDefinition
{
    /** @var array<int, object> */
    public static array $fields = [];

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('media')
            ->structure(self::$fields)
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
