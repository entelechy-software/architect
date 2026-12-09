<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Localization;

use Entelechy\Architect\Tests\TestCase;

class JsonTranslationsTest extends TestCase
{
    public function test_package_registers_its_english_json_translation_catalog(): void
    {
        $this->assertTrue(app('translator')->hasForLocale('Remove', 'en'));
        $this->assertSame('Updated 3 s ago', __('Updated :count s ago', ['count' => 3]));
        $this->assertSame('Add row', __('architect::architect.key_value_add_row'));
    }

    public function test_application_json_translations_can_override_package_copy(): void
    {
        app('translator')->addJsonPath(__DIR__.'/../Fixtures/lang');
        app()->setLocale('fr');

        $this->assertSame('Supprimer', __('Remove'));
    }

    public function test_application_package_translations_can_override_package_copy(): void
    {
        app('translator')->addLines([
            'architect.key_value_add_row' => 'Ajouter une ligne',
        ], 'fr', 'architect');
        app()->setLocale('fr');

        $this->assertSame('Ajouter une ligne', __('architect::architect.key_value_add_row'));
    }
}
