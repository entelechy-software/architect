<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\TextField;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\Input;
use Entelechy\Architect\Tests\TestCase;

class InputTest extends TestCase
{
    public function test_type_creates_a_named_input(): void
    {
        $input = Input::type('text')
            ->name('title')
            ->title('Article title');

        $this->assertInstanceOf(TextField::class, $input);
        $this->assertSame('title', $input->getName());
        $this->assertSame('Article title', $input->getTitle());
        $this->assertSame('Article title', $input->getLabel());
    }

    public function test_unknown_type_lists_valid_types(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage("Unknown input type 'unknown'");

        Input::type('unknown');
    }

    public function test_masks_add_the_expected_validation_rule(): void
    {
        $this->assertContains(
            'regex:/^\d{2}-\d{2}-\d{2}$/',
            Input::type('text')->name('sort_code')->mask('sort_code')->getRules(),
        );

        $this->assertContains(
            'regex:/^\+?[1-9]\d{6,14}$/',
            Input::type('text')->name('phone')->mask('phone')->getRules(),
        );
    }

    public function test_custom_masks_compile_to_a_pattern_that_matches_the_shape(): void
    {
        $rule = static function (string $mask): string {
            foreach (Input::type('text')->name('code')->mask($mask)->getRules() as $candidate) {
                if (is_string($candidate) && str_starts_with($candidate, 'regex:')) {
                    return substr($candidate, 6);
                }
            }

            return '';
        };

        $this->assertSame('/^\d\d-[A-Za-z][A-Za-z][A-Za-z0-9][A-Za-z0-9]$/', $rule('99-AA**'));
        $this->assertSame(1, preg_match($rule('99-AA**'), '12-ab7Z'));
        $this->assertSame(0, preg_match($rule('99-AA**'), '12-ab7'));
        $this->assertSame(0, preg_match($rule('99-AA**'), '12-ab7!'));
        $this->assertSame(1, preg_match($rule('(999) 999-9999'), '(020) 555-0123'));
        $this->assertSame(0, preg_match($rule('(999) 999-9999'), '020 555 0123'));
        $this->assertSame(1, preg_match($rule('99#99:99'), '12#34:56'));
        $this->assertSame(0, preg_match($rule('99.99'), '12x34'));
        $this->assertSame(1, preg_match($rule('99/99'), '12/34'));
    }

    public function test_autocomplete_options_are_configured_on_a_text_input(): void
    {
        $input = Input::type('text')
            ->name('city')
            ->autocomplete(['ldn' => 'London', 'man' => 'Manchester']);

        $this->assertTrue($input->hasAutocomplete());
        $this->assertSame(
            ['ldn' => 'London', 'man' => 'Manchester'],
            $input->getAutocompleteOptions(static fn (string $field): mixed => null),
        );
    }

    public function test_form_requires_named_inputs(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage('Every input must declare a name()');

        FormBuilder::make()->structure([
            Input::type('text'),
        ])->build();
    }

    public function test_form_rejects_duplicate_input_names(): void
    {
        $this->expectException(\LogicException::class);
        $this->expectExceptionMessage("Duplicate input name 'title'");

        FormBuilder::make()->structure([
            Input::type('text')->name('title'),
            Input::type('textarea')->name('title'),
        ])->build();
    }
}
