<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Navigator\WorkspaceTabsDefinition;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Support\Facades\View;
use Livewire\Livewire;

class ModuleClientLocalizationTest extends TestCase
{
    public function test_views_pass_translations_and_preserve_host_overrides(): void
    {
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => [
                'Name this bookmark' => "Choose 'a' name",
                'Exporting a specific selection (:count record(s)) is not yet available — use the toolbar Export instead.' => ':count selected — :count pending',
                'This tab has unsaved changes. Close it and discard changes?' => "Discard 'changes'?",
                'Open Tabs' => 'Workspace tabs',
            ]]],
            'architect' => ['architect' => ['test' => [
                'cancel_button' => 'Dismiss',
                'export_button' => 'Download',
            ]]],
        ]);
        app()->setLocale('test');

        $table = Livewire::test(Engine::class, ['definitionClass' => ModuleClientLocalizationDefinition::class])->html();
        $this->assertStringContainsString('Choose \\\\u0027a\\\\u0027 name', $table);
        $this->assertStringContainsString(':count selected', $table);
        $this->assertStringContainsString('Dismiss', $table);
        $this->assertStringContainsString('Download', $table);

        $tabs = $this->renderTabs();
        $this->assertStringContainsString('Discard \\\\u0027changes\\\\u0027?', $tabs);
        $this->assertStringContainsString('Workspace tabs', $tabs);
    }

    public function test_english_source_strings_are_supplied_when_no_override_exists(): void
    {
        $table = Livewire::test(Engine::class, ['definitionClass' => ModuleClientLocalizationDefinition::class])->html();
        $this->assertStringContainsString('Name this bookmark', $table);
        $this->assertStringContainsString('Copying :count record(s) to the clipboard is not yet available.', $table);
        $this->assertStringContainsString('Cancel', $table);

        $tabs = $this->renderTabs();
        $this->assertStringContainsString('This tab has unsaved changes. Close it and discard changes?', $tabs);
        $this->assertStringContainsString('Open Tabs', $tabs);
    }

    public function test_package_and_published_engine_localize_labels_and_dynamic_messages(): void
    {
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        app('translator')->setLoaded([
            '*' => ['*' => ['test' => [
                'Name this bookmark' => "Bookmark 'name'",
                'Search' => 'Find',
                'Changes saved successfully' => 'Changes recorded',
                ':count selected' => ':count chosen',
                '{1} Copy :count row as tab-separated text|[2,*] Copy :count rows as tab-separated text' => '{1} One row :count|[2,*] Many rows :count',
                'Archive record' => 'Store record',
                'Type :phrase to confirm archiving this record.' => 'Confirm :phrase now.',
                'Delete record permanently' => 'Remove record',
                'Type :phrase to confirm permanent deletion.' => 'Delete using :phrase.',
                'This table is view-only.' => 'Read-only table.',
            ]]],
            'architect' => ['architect' => ['test' => ['cancel_button' => 'Dismiss']]],
        ]);
        app()->setLocale('test');

        $copyRows = '{1} Copy :count row as tab-separated text|[2,*] Copy :count rows as tab-separated text';
        $this->assertSame('One row 1', trans_choice($copyRows, 1));
        $this->assertSame('Many rows 2', trans_choice($copyRows, 2));

        foreach ([false, true] as $published) {
            if ($published) {
                View::prependNamespace('architect', __DIR__.'/../../../test-site/resources/views/vendor/architect');
                View::flushFinderCache();
            }

            $table = Livewire::test(Engine::class, ['definitionClass' => ModuleClientLocalizationDefinition::class]);
            if ($published) {
                $this->assertStringNotContainsString('data-arch-root', $table->html());
            } else {
                $this->assertStringContainsString('data-arch-root', $table->html());
            }
            $table->assertSee('aria-label="Find"', false)
                ->assertSee('Changes recorded')
                ->assertSee('Read-only table.')
                ->assertSee('Bookmark \\\\u0027name\\\\u0027', false)
                ->set('selected', [1])
                ->assertSee('1 chosen')
                ->assertSee('No selected rows are visible on this page')
                ->set('selected', [1, 2])
                ->assertSee('2 chosen')
                ->set('pendingArchiveId', 1)
                ->set('pendingArchiveRequiredPhrase', '<archive>')
                ->assertSee('Store record')
                ->assertSee('Confirm <strong class="text-gray-700 dark:text-gray-200">&lt;archive&gt;</strong> now.', false)
                ->assertSee('Dismiss')
                ->set('pendingArchiveId', null)
                ->set('pendingDeleteId', 1)
                ->set('pendingDeleteRequiredPhrase', '<delete>')
                ->assertSee('Remove record')
                ->assertSee('Delete using <strong class="text-gray-700 dark:text-gray-200">&lt;delete&gt;</strong>.', false);
        }
    }

    private function renderTabs(): string
    {
        return view('architect::navigator.module-tabs-manager', [
            'hasError' => false,
            'isLoading' => false,
            'definition' => new WorkspaceTabsDefinition('test', false, 10, [], [], false, false, 0, false, false),
            'openTabs' => [],
            'recentlyClosed' => [],
            'staleTabs' => [],
        ])->render();
    }
}

final class ModuleClientLocalizationDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Members')
            ->model(\stdClass::class)
            ->permissions(read: 'members.read', create: 'members.create', modify: 'members.modify', remove: 'members.remove')
            ->readOnly()
            ->selectableRows()
            ->archivable(phraseRequired: true)
            ->deletable(phraseRequired: true)
            ->build();
    }
}
