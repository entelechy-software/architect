<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

abstract class StyleTestCase extends TestCase
{
    /** @param  array<string, mixed>  $data */
    protected function render(string $template, array $data = []): string
    {
        return Blade::render($template, $data);
    }

    /** The opening tag of the first element whose class list contains `$class`. */
    protected function tag(string $html, string $class): string
    {
        $this->assertSame(1, preg_match('/<[a-z0-9]+\b[^>]*class="[^"]*\b'.preg_quote($class, '/').'\b[^"]*"[^>]*>/s', $html, $m), "No <{$class}> in: {$html}");

        return $m[0];
    }
}
