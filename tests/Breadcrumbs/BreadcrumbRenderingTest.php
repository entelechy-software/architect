<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Breadcrumbs;

use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\Blade;

class BreadcrumbRenderingTest extends TestCase
{
    public function test_breadcrumb_component_renders_dropdown_menu_items(): void
    {
        $html = Blade::render(<<<'BLADE'
    <x-architect::breadcrumbs :items="$items" />
BLADE, [
            'items' => [
                [
                    'title' => 'Admin',
                    'url' => '/admin',
                    'menu' => [
                        ['title' => 'Dashboard', 'url' => '/admin/dashboard'],
                        ['title' => 'Users', 'url' => '/admin/users'],
                    ],
                ],
                ['title' => 'Settings'],
            ],
        ]);

        $this->assertStringContainsString('arch-breadcrumb-item__toggle', $html);
        $this->assertStringContainsString('aria-haspopup="menu"', $html);
        $this->assertStringContainsString('aria-label="Open Admin menu"', $html);
        $this->assertSame(2, substr_count($html, 'role="menuitem" tabindex="-1"'));
        $this->assertStringContainsString('Dashboard', $html);
        $this->assertStringContainsString('Users', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
    }

    public function test_breadcrumb_and_menu_labels_support_host_translation_and_override(): void
    {
        app('translator')->setLoaded(['*' => ['*' => ['test' => [
            'Breadcrumb' => 'Translated trail',
            'Open :title menu' => 'Menu for :title',
        ]]]]);
        app()->setLocale('test');

        $html = Blade::render('<x-architect::breadcrumbs :items="$items" aria-label="Orders trail" />', [
            'items' => [['title' => 'Orders', 'menu' => [['title' => 'All', 'url' => '/orders']]]],
        ]);
        $this->assertStringContainsString('aria-label="Orders trail"', $html);
        $this->assertStringContainsString('aria-label="Menu for Orders"', $html);
        $this->assertStringNotContainsString('aria-label="Translated trail"', $html);
    }
}
