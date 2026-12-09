<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Forms;

use Entelechy\Architect\Forms\Fields\LookupField;
use Entelechy\Architect\Forms\Fields\SelectField;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\ViewErrorBag;

class ChoicePlaceholderLocalizationTest extends TestCase
{
    public function test_default_placeholder_is_translatable_and_custom_values_are_preserved(): void
    {
        view()->share('errors', new ViewErrorBag);
        app('translator')->addLines([
            'architect.forms_select_placeholder' => '— Choisir —',
        ], 'test', 'architect');
        app()->setLocale('test');

        foreach ([SelectField::class, LookupField::class] as $class) {
            $field = $class::make('choice');
            $render = fn ($value) => view($value->getViewName(), ['field' => $value, 'get' => fn () => null, 'errors' => new ViewErrorBag])->render();

            $this->assertStringContainsString('— Choisir —', $render($field));
            $this->assertStringContainsString('Custom choice', $render($field->placeholder('Custom choice')));
        }
    }

    public function test_english_placeholder_is_unchanged(): void
    {
        view()->share('errors', new ViewErrorBag);
        app('translator')->addLines([
            'architect.forms_select_placeholder' => '— Select —',
        ], 'en', 'architect');
        $field = SelectField::make('choice');
        $html = view($field->getViewName(), ['field' => $field, 'get' => fn () => null, 'errors' => new ViewErrorBag])->render();
        $this->assertStringContainsString('— Select —', $html);
    }
}
