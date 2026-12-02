<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\Fields\OtpField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Livewire\FormEngine;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Config;
use Livewire\Livewire;

class OtpSegmentedTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        SegmentedOtpFormDefinition::$saved = null;
    }

    private function otp(OtpField $field)
    {
        SegmentedOtpFormDefinition::$field = $field;

        return Livewire::test(FormEngine::class, ['definitionClass' => SegmentedOtpFormDefinition::class]);
    }

    public function test_the_single_box_is_still_the_default(): void
    {
        $html = $this->otp(OtpField::make('code'))->html();

        $this->assertFalse(OtpField::make('code')->isSegmented());
        $this->assertStringContainsString('arch-input--otp"', $html);
        $this->assertStringNotContainsString('data-otp-index', $html);
    }

    public function test_a_segmented_field_renders_one_labelled_box_per_digit(): void
    {
        $html = $this->otp(OtpField::make('code')->label('Security code')->length(4)->segmented())->html();

        $this->assertSame(4, substr_count($html, 'data-otp-index='));
        $this->assertStringContainsString('role="group"', $html);
        $this->assertStringContainsString('aria-labelledby="field-code-label"', $html);
        $this->assertStringContainsString('aria-label="Digit 1 of 4"', $html);
        $this->assertStringContainsString('aria-label="Digit 4 of 4"', $html);
        $this->assertSame(1, substr_count($html, 'autocomplete="one-time-code"'), 'only the first box asks for the SMS code');
        $this->assertStringContainsString('inputmode="numeric"', $html);
        $this->assertStringContainsString('submitOnComplete: false', $html);
    }

    public function test_both_layouts_expose_feedback_after_validation(): void
    {
        foreach ([false, true] as $segmented) {
            $form = $this->otp(OtpField::make('code')->label('Code')->hint('Enter four digits')->length(4)->segmented($segmented)->required());
            $form->assertSee('field-code-hint', false)->call('submit')->assertHasErrors(['formData.code'])
                ->assertSee('aria-invalid="true"', false)
                ->assertSee('aria-describedby="field-code-hint field-code-error"', false)
                ->set('formData.code', '1234')->call('submit')->assertHasNoErrors()
                ->assertDontSee('aria-invalid="true"', false);
        }
    }

    public function test_submit_on_complete_is_passed_to_the_component(): void
    {
        $html = $this->otp(OtpField::make('code')->segmented()->submitOnComplete())->html();

        $this->assertStringContainsString('submitOnComplete: true', $html);
        $this->assertTrue(OtpField::make('c')->submitOnComplete()->shouldSubmitOnComplete());
    }

    public function test_the_server_rules_are_unchanged_by_the_layout(): void
    {
        $this->assertSame(OtpField::make('code')->length(4)->getRules(), OtpField::make('code')->length(4)->segmented()->getRules());

        $this->otp(OtpField::make('code')->length(4)->segmented())->set('formData.code', '123')->call('submit')->assertHasErrors(['formData.code']);
        $this->otp(OtpField::make('code')->length(4)->segmented())->set('formData.code', '12a4')->call('submit')->assertHasErrors(['formData.code']);
        $this->otp(OtpField::make('code')->length(4)->segmented())->set('formData.code', '1234')->call('submit')->assertHasNoErrors();

        $this->assertSame('1234', SegmentedOtpFormDefinition::$saved['code'] ?? null);
    }
}

final class SegmentedOtpFormDefinition implements ProvidesFormDefinition
{
    public static mixed $field = null;

    /** @var array<string, mixed>|null */
    public static ?array $saved = null;

    public static function definition(): ArchitectFormDefinition
    {
        return FormBuilder::make('otp')->structure([self::$field])->saveUsing(function (array $data): void {
            self::$saved = $data;
        })->build();
    }
}
