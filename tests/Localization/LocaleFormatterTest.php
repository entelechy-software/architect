<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Localization;

use Entelechy\Architect\Support\LocaleFormatter;
use Entelechy\Architect\Tests\TestCase;

class LocaleFormatterTest extends TestCase
{
    public function test_active_locale_is_canonicalized_for_icu(): void
    {
        app()->setLocale('en-US');

        $this->assertSame('en_US', LocaleFormatter::locale());
    }

    public function test_unknown_active_locale_uses_the_configured_fallback_locale(): void
    {
        config(['app.fallback_locale' => 'fr']);
        app()->setLocale('docs-example');

        $this->assertSame('fr', LocaleFormatter::locale());
    }
}
