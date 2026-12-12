<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use DOMDocument;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Forms\Fields\SignaturePadField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Input;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Forms\Validation\SignatureDataUrl;
use Entelechy\Architect\Support\Maturity;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;

class SignaturePadFieldTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        SignatureFormDefinition::$field = SignaturePadField::make('signature');
        SignatureFormDefinition::$fill = [];
        SignatureFormDefinition::$saved = null;
    }

    public function test_configuration_is_bounded_and_immutable(): void
    {
        $field = SignaturePadField::make('signature');
        $configured = $field
            ->penColor('#172554')
            ->backgroundColor('#f8fafc')
            ->dimensions(800, 300)
            ->strokeWidth(3.25)
            ->maxBytes(100_000);

        $this->assertSame('#000000', $field->getPenColor());
        $this->assertSame('#ffffff', $field->getBackgroundColor());
        $this->assertSame(640, $field->getWidth());
        $this->assertSame(220, $field->getHeight());
        $this->assertSame(2.5, $field->getStrokeWidth());
        $this->assertSame(262_144, $field->getMaxBytes());

        $this->assertSame('#172554', $configured->getPenColor());
        $this->assertSame('#f8fafc', $configured->getBackgroundColor());
        $this->assertSame(800, $configured->getWidth());
        $this->assertSame(300, $configured->getHeight());
        $this->assertSame(3.25, $configured->getStrokeWidth());
        $this->assertSame(100_000, $configured->getMaxBytes());
        $this->assertContainsOnlyInstancesOf(SignatureDataUrl::class, array_filter(
            $configured->getRules(),
            static fn (mixed $rule): bool => $rule instanceof SignatureDataUrl,
        ));
    }

    public function test_configuration_rejects_unbounded_canvas_output(): void
    {
        foreach ([
            fn () => SignaturePadField::make('signature')->dimensions(0, 100),
            fn () => SignaturePadField::make('signature')->dimensions(SignaturePadField::MAX_WIDTH + 1, 100),
            fn () => SignaturePadField::make('signature')->strokeWidth(INF),
            fn () => SignaturePadField::make('signature')->strokeWidth(0),
            fn () => SignaturePadField::make('signature')->maxBytes(0),
            fn () => SignaturePadField::make('signature')->maxBytes(SignaturePadField::MAX_BYTES + 1),
        ] as $configure) {
            try {
                $configure();
                $this->fail('Expected invalid Signature Pad configuration to throw.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_png_data_url_validation_accepts_only_bounded_complete_pngs(): void
    {
        $field = SignaturePadField::make('signature');
        $valid = self::pngDataUrl(2, 1);

        $this->assertTrue($this->passes($field->getRules(), $valid));
        $this->assertFalse($this->passes($field->getRules(), 'data:image/jpeg;base64,'.base64_encode('not png')));
        $this->assertFalse($this->passes($field->getRules(), 'data:image/png;base64,not+base64'));
        $this->assertFalse($this->passes($field->getRules(), self::corruptPngDataUrl()));
        $this->assertFalse($this->passes($field->getRules(), self::invalidStreamDataUrl()));
        $this->assertFalse($this->passes($field->dimensions(1, 1)->getRules(), self::pngDataUrl(2, 1)));
        $this->assertFalse($this->passes($field->maxBytes(strlen(base64_decode(substr($valid, 22), true)) - 1)->getRules(), $valid));
    }

    public function test_required_and_optional_values_preserve_the_nullable_contract(): void
    {
        $optional = SignaturePadField::make('signature');
        $required = SignaturePadField::make('signature')->required();

        $this->assertTrue($this->passes($optional->getRules(), null));
        $this->assertFalse($this->passes($required->getRules(), null));
        $this->assertFalse($this->passes($required->getRules(), ''));
        $this->assertTrue($this->passes($required->getRules(), self::pngDataUrl()));
    }

    public function test_livewire_round_trips_valid_signatures_and_rejects_malformed_values(): void
    {
        SignatureFormDefinition::$saved = null;
        SignatureFormDefinition::$field = SignaturePadField::make('signature')->required();
        $valid = self::pngDataUrl();

        $this->engine()
            ->set('formData.signature', 'data:image/png;base64,garbage')
            ->call('submit')
            ->assertHasErrors(['formData.signature']);
        $this->assertNull(SignatureFormDefinition::$saved);

        $this->engine()
            ->set('formData.signature', $valid)
            ->call('submit')
            ->assertHasNoErrors();
        $this->assertSame($valid, SignatureFormDefinition::$saved['signature']);
    }

    public function test_rendered_control_has_canvas_actions_errors_and_accessibility_relationships(): void
    {
        SignatureFormDefinition::$field = SignaturePadField::make('signature')
            ->label('Approval signature')
            ->hint('Sign to approve')
            ->dimensions(720, 260)
            ->required();
        $component = $this->engine();
        $component->call('submit')->assertHasErrors(['formData.signature']);
        $html = $component->html();

        $this->assertStringContainsString('architectSignaturePad', $html);
        $this->assertStringContainsString('class="arch-signature-pad', $html);
        $this->assertStringContainsString('width="720"', $html);
        $this->assertStringContainsString('height="260"', $html);
        $this->assertStringContainsString('Undo last stroke', $html);
        $this->assertStringContainsString('Clear signature', $html);

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $canvas = $document->getElementById('field-signature');
        $this->assertNotNull($canvas);
        $this->assertSame('field-signature-label', $canvas->getAttribute('aria-labelledby'));
        $this->assertSame('true', $canvas->getAttribute('aria-required'));
        $this->assertSame('true', $canvas->getAttribute('aria-invalid'));
        $this->assertStringContainsString('field-signature-signature-instructions', $canvas->getAttribute('aria-describedby'));
        $this->assertStringContainsString('field-signature-hint', $canvas->getAttribute('aria-describedby'));
        $this->assertStringContainsString('field-signature-error', $canvas->getAttribute('aria-describedby'));
    }

    public function test_read_only_signature_is_locked_while_remaining_available_to_read(): void
    {
        SignatureFormDefinition::$field = SignaturePadField::make('signature')->readOnly();
        SignatureFormDefinition::$fill = ['signature' => self::pngDataUrl()];

        $this->engine()
            ->assertSeeHtml('data-readonly="true"')
            ->assertSeeHtml('data-locked="true"')
            ->assertSeeHtml('aria-disabled="true"');
    }

    public function test_signature_is_available_through_input_and_stable_in_the_registry(): void
    {
        $this->assertInstanceOf(SignaturePadField::class, Input::type('signature'));
        $this->assertContains('signature', Input::types());

        $entry = $this->app->make(ControlRegistry::class)->get('signature-pad');
        $this->assertNotNull($entry);
        $this->assertSame(Maturity::Stable, $entry->maturity());
    }

    /** @param array<int, mixed> $rules */
    private function passes(array $rules, mixed $value): bool
    {
        return Validator::make(['signature' => $value], ['signature' => $rules])->passes();
    }

    private function engine()
    {
        return Livewire::test(FormEngine::class, ['definitionClass' => SignatureFormDefinition::class]);
    }

    private static function pngDataUrl(int $width = 1, int $height = 1): string
    {
        $header = pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0);
        $pixels = str_repeat("\x00".str_repeat("\x00\x00\x00\xff", $width), $height);
        $png = "\x89PNG\r\n\x1a\n"
            .self::chunk('IHDR', $header)
            .self::chunk('IDAT', gzcompress($pixels, 9))
            .self::chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private static function corruptPngDataUrl(): string
    {
        $url = self::pngDataUrl();
        $png = base64_decode(substr($url, 22), true);
        $png[29] = chr(ord($png[29]) ^ 1);

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private static function invalidStreamDataUrl(): string
    {
        $header = pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0);
        $png = "\x89PNG\r\n\x1a\n"
            .self::chunk('IHDR', $header)
            .self::chunk('IDAT', 'not-zlib-data')
            .self::chunk('IEND', '');

        return 'data:image/png;base64,'.base64_encode($png);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}

final class SignatureFormDefinition implements ProvidesFormDefinition
{
    public static SignaturePadField $field;

    /** @var array<string, mixed> */
    public static array $fill = [];

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('signature-test')
            ->structure([self::$field])
            ->fill(self::$fill)
            ->saveUsing(function (array $data): void {
                self::$saved = $data;
            })
            ->build();
    }
}
