<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Import\ImportProcessor;
use Entelechy\Architect\Table\Livewire\ImportWizard;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Livewire\Livewire;

class ImportWizardLocalizationTest extends TestCase
{
    public function test_import_wizard_copy_uses_package_translations_and_host_overrides(): void
    {
        app('translator')->setLoaded([
            'architect' => ['architect' => ['test' => [
                'import_csv_title' => 'Load member data',
                'import_columns_heading' => 'Required fields',
                'import_valid_count' => ':count accepted',
                'import_ready' => 'Ready for review',
                'import_no_imports' => 'No member imports yet.',
            ]]],
        ]);
        app()->setLocale('test');

        $wizard = Livewire::test(ImportWizard::class, ['definitionClass' => LocalizedImportDefinition::class])
            ->set('open', true)
            ->assertSee('Load member data')
            ->assertSee('Required fields')
            ->assertSee('Upload & Preview');

        $wizard->set('step', 2)
            ->set('validCount', 3)
            ->set('duplicateCount', 2)
            ->assertSee('3 accepted')
            ->assertSee('2 duplicates');

        $wizard->set('step', 3)->assertSee('Ready for review');
        $wizard->set('historyOpen', true)->assertSee('No member imports yet.');
    }

    public function test_import_parser_errors_use_package_translations(): void
    {
        app('translator')->setLoaded([
            'architect' => ['architect' => ['test' => [
                'import_csv_empty' => 'The uploaded file has no rows.',
            ]]],
        ]);
        app()->setLocale('test');

        $result = app(ImportProcessor::class)->parse('', ['name' => 'Name'], 10);

        $this->assertSame(['The uploaded file has no rows.'], $result['globalErrors']);
    }

    public function test_english_import_copy_remains_available(): void
    {
        Livewire::test(ImportWizard::class, ['definitionClass' => LocalizedImportDefinition::class])
            ->set('open', true)
            ->assertSee('Import CSV')
            ->assertSee('Importable columns')
            ->assertSee('Upload & Preview');
    }
}

final class LocalizedImportDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Members')
            ->model(\stdClass::class)
            ->permissions(read: 'members.read', create: 'members.create', modify: 'members.modify', remove: 'members.remove')
            ->column(Column::make('name'))
            ->importable(columns: ['name'], permission: 'members.create')
            ->build();
    }
}
