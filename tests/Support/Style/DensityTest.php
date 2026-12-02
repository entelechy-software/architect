<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Support\Style;

use Entelechy\Architect\Tests\TestCase;

class DensityTest extends TestCase
{
    public function test_density_presets_define_all_shared_gaps_without_changing_control_dimensions(): void
    {
        $css = file_get_contents(__DIR__.'/../../../resources/css/architect.css');
        $this->assertIsString($css);
        foreach (['compact', 'standard'] as $density) {
            preg_match('/\[data-arch-density="'.preg_quote($density, '/').'"\] \{([^}]*)\}/', $css, $match);
            $this->assertArrayHasKey(1, $match);
            foreach (['xs', 'sm', 'md', 'lg', 'xl'] as $size) {
                $this->assertStringContainsString('--arch-gap-'.$size.':', $match[1]);
            }
            $this->assertStringNotContainsString('padding:', $match[1]);
            $this->assertStringNotContainsString('font-size:', $match[1]);
        }
    }
}
