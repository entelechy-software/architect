<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Stats;

use DOMDocument;
use DOMXPath;
use Entelechy\Architect\Stats\ArchitectStatDefinition;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\Livewire\DashboardEngine;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class DashboardLocalizationTest extends TestCase
{
    public function test_dashboard_interface_and_date_label_can_be_translated(): void
    {
        app('translator')->addLines([
            'architect.stats_date_range' => 'Dates:',
            'architect.stats_select_date_range' => 'Choose dates…',
            'architect.stats_customise' => 'Arrange',
            'architect.stats_presets' => 'Layouts',
            'architect.stats_name_layout' => 'Name layout…',
            'architect.stats_no_saved_presets' => 'No layouts saved',
            'architect.stats_reset_layout' => 'Restore layout',
            'architect.stats_no_data_period' => 'No matching data.',
            'architect.stats_category' => 'Group',
        ], 'test', 'architect');
        app()->setLocale('test');

        $dashboard = Livewire::test(DashboardEngine::class, ['definitionClass' => LocalizedDashboardDefinition::class]);
        $dashboard->assertSee('Dates:')->assertSee('Choose dates…')->assertSee('Arrange')
            ->assertSee('Layouts')->assertSee('No layouts saved')->assertSee('Restore layout');

        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($dashboard->html());
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new DOMXPath($document);
        $this->assertSame(1, $xpath->query("//label[.//span[contains(., 'Dates:')]]//input[@x-ref='dateInput']")->length);

        $section = (object) ['title' => null, 'scrollableHeight' => null];
        foreach (['table', 'crosstab'] as $type) {
            $html = view("architect::stats.sections.{$type}", ['section' => $section, 'data' => []])->render();
            $this->assertStringContainsString('No matching data.', $html);
        }
        $html = view('architect::stats.sections.crosstab', [
            'section' => $section,
            'data' => ['rows' => [['label' => 'A', 'counts' => []]]],
        ])->render();
        $this->assertStringContainsString('Group', $html);
    }

    public function test_dashboard_english_defaults_remain_unchanged(): void
    {
        Livewire::test(DashboardEngine::class, ['definitionClass' => LocalizedDashboardDefinition::class])
            ->assertSee('Date range:')->assertSee('Select date range…')->assertSee('Customise');
    }
}

final class LocalizedDashboardDefinition implements ProvidesStatDefinition
{
    public static function definition(): ArchitectStatDefinition
    {
        return StatBuilder::make()->type('dashboard')->pageTitle('Example dashboard')->build();
    }
}
