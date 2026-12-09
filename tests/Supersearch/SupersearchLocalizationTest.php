<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Supersearch;

use Entelechy\Architect\Supersearch\ArchitectSupersearchDefinition;
use Entelechy\Architect\Supersearch\Contracts\ProvidesSupersearchDefinition;
use Entelechy\Architect\Supersearch\Livewire\SupersearchEngine;
use Entelechy\Architect\Supersearch\SupersearchBuilder;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class SupersearchLocalizationTest extends TestCase
{
    public function test_default_placeholder_and_interface_use_host_translations(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => [
                'Search' => 'Find',
                'Close (Esc)' => 'Dismiss (Esc)',
                'Navigate' => 'Move',
                'Select' => 'Choose',
                'Close' => 'Dismiss',
                'Copied to clipboard' => 'Copied',
                'Recent searches' => 'Recent queries',
                'Remove' => 'Remove query',
                'Start typing to search…' => 'Enter a query…',
                'No results found' => 'Nothing found',
                'Try different keywords or check your spelling.' => 'Try another query.',
            ]]],
        ]);
        app('translator')->addLines([
            'architect.supersearch_default_placeholder' => "Find 'anything'…",
        ], 'test', 'architect');
        app()->setLocale('test');

        $this->assertSame("Find 'anything'…", SupersearchBuilder::make()->build()->placeholder);
        $this->assertSame('Custom', SupersearchBuilder::make()->placeholder('Custom')->build()->placeholder);

        $search = Livewire::test(SupersearchEngine::class, ['definitionClass' => LocalizedSearchDefinition::class]);
        $search->assertSee('aria-label="Find"', false)
            ->assertSee('Dismiss (Esc)')
            ->assertSee('Recent queries')
            ->assertSee('Enter a query…')
            ->assertSee('Copied')
            ->assertSee('Move')
            ->assertSee('Choose');
        $search->set('lastQuery', 'query')->assertSee('Nothing found')->assertSee('Try another query.');

        $this->assertStringContainsString('Find \\u0027anything\\u0027', $search->html());
    }

    public function test_english_defaults_remain_unchanged(): void
    {
        app('translator')->addLines([
            'architect.supersearch_default_placeholder' => 'Search or jump to…',
        ], 'en', 'architect');
        $this->assertSame('Search or jump to…', SupersearchBuilder::make()->build()->placeholder);
        Livewire::test(SupersearchEngine::class, ['definitionClass' => LocalizedSearchDefinition::class])
            ->assertSee('aria-label="Search"', false)
            ->assertSee('Recent searches')
            ->assertSee('Start typing to search…');
    }
}

final class LocalizedSearchDefinition implements ProvidesSupersearchDefinition
{
    public static function definition(): ArchitectSupersearchDefinition
    {
        return SupersearchBuilder::make()->build();
    }
}
