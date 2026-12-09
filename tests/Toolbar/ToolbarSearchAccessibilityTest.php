<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Toolbar;

use Entelechy\Architect\Tests\TestCase;
use Entelechy\Architect\Toolbar\ArchitectToolbarDefinition;
use Entelechy\Architect\Toolbar\Contracts\ProvidesToolbarDefinition;
use Entelechy\Architect\Toolbar\Items\ToolbarSearch;
use Entelechy\Architect\Toolbar\Livewire\ToolbarEngine;
use Livewire\Livewire;

class ToolbarSearchAccessibilityTest extends TestCase
{
    public function test_search_and_clear_have_accessible_names_and_clear_is_keyboard_reachable(): void
    {
        app('translator')->addLines(['architect.toolbar_search' => 'Search'], 'en', 'architect');
        $html = Livewire::test(ToolbarEngine::class, ['definitionClass' => SearchToolbarDefinition::class])->html();
        $document = new \DOMDocument;
        $previous = libxml_use_internal_errors(true);
        try {
            $document->loadHTML($html);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
        $xpath = new \DOMXPath($document);
        $this->assertSame(1, $xpath->query("//div[@style='display: contents']//div[@role='toolbar']")->length);
        $this->assertSame(1, $xpath->query("//input[@type='search' and @aria-label='Search']")->length);
        $clear = $xpath->query("//button[@aria-label='Clear search']")->item(0);
        $this->assertNotNull($clear);
        $this->assertNull($clear->attributes?->getNamedItem('tabindex'));
        $this->assertSame(1, $xpath->query("//*[@role='listbox' and @aria-label='Search suggestions']")->length);
    }

    public function test_host_translations_and_explicit_labels_are_preserved(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => [
                'Toolbar' => 'Actions',
                'Search' => 'Find',
                'Clear search' => 'Clear query',
                ':label suggestions' => 'Suggestions for :label',
                'Searching…' => 'Finding…',
                'No results found.' => 'No matches.',
            ]]],
        ]);
        app('translator')->addLines(['architect.toolbar_search' => 'Find'], 'test', 'architect');
        app()->setLocale('test');

        $search = Livewire::test(ToolbarEngine::class, ['definitionClass' => SearchToolbarDefinition::class]);
        $search->assertSee('aria-label="Actions"', false)
            ->assertSee('aria-label="Find"', false)
            ->assertSee('aria-label="Clear query"', false)
            ->assertSee('aria-label="Suggestions for Find"', false);
        $search->set('searchLoading.query', true)->assertSee('Finding…');
        $search->set('searchLoading.query', false)->set('searchValues.query', 'missing')->assertSee('No matches.');
        $this->assertSame('Custom', ToolbarSearch::make('query')->label('Custom')->getLabel());
    }
}

final class SearchToolbarDefinition implements ProvidesToolbarDefinition
{
    public static function definition(): ArchitectToolbarDefinition
    {
        return new ArchitectToolbarDefinition(
            key: 'search-accessibility',
            items: [ToolbarSearch::make('query')->suggest()],
            persistConfig: [],
            boundTarget: null,
            size: 'md',
            bordered: true,
            sticky: false,
        );
    }
}
