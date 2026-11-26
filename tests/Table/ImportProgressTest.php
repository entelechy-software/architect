<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Notifications\Models\ArchitectProgress as Progress;
use Entelechy\Architect\Notifications\ProgressBuilder;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Import\ImportProcessor;
use Entelechy\Architect\Table\Livewire\ImportWizard;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\TestCase;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Auth\User;
use Illuminate\Pagination\LengthAwarePaginator as ConcretePaginator;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

class ImportProgressTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        ProgressBuilder::resetThrottle();
        Config::set('architect.progress.throttle_ms', 0);
        ProgressImportModel::$created = [];
    }

    /** @return array{0: ArchitectTableDefinition, 1: array<string, Column>} */
    private function definition(): array
    {
        $this->app->bind(ProgressImportModel::class, fn () => new ProgressImportModel);
        $definition = TableBuilder::make()
            ->title('Widgets')
            ->model(ProgressImportModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove')
            ->column(Column::make('name'))
            ->importable(columns: ['name'], permission: 'w.create', allowPartialImport: true)
            ->build();

        return [$definition, ['name' => Column::make('name')]];
    }

    private function rows(int $count, int $invalid = 0): array
    {
        return array_map(fn (int $i): array => ['values' => ['name' => "Widget {$i}"], 'errors' => $i < $invalid ? ['name' => ['bad']] : [], 'duplicate' => false], range(0, $count - 1));
    }

    public function test_the_processor_reports_rows_done_out_of_rows_being_imported(): void
    {
        [$definition, $columns] = $this->definition();
        $calls = [];

        app(ImportProcessor::class)->commit($definition, $this->rows(4), $columns, 'w.csv', 1, false, '', function (int $done, int $total) use (&$calls): void {
            $calls[] = [$done, $total];
        });

        $this->assertSame([[0, 4], [1, 4], [2, 4], [3, 4], [4, 4]], $calls);
        $this->assertCount(4, ProgressImportModel::$created);
    }

    public function test_it_still_commits_without_a_progress_callback(): void
    {
        [$definition, $columns] = $this->definition();

        $batch = app(ImportProcessor::class)->commit($definition, $this->rows(3), $columns, 'w.csv', 1, false);

        $this->assertSame(3, $batch->imported_rows);
    }

    private function wizard(int $rows = 3, int $invalid = 0)
    {
        $user = new class extends User
        {
            protected $attributes = ['id' => 9];
        };
        $this->actingAs($user);
        $this->app->bind(ProgressImportModel::class, fn () => new ProgressImportModel);
        PresetImportWizard::$rows = $this->rows($rows, $invalid);
        PresetImportWizard::$invalid = $invalid;

        return Livewire::test(PresetImportWizard::class);
    }

    public function test_committing_an_import_reports_live_progress_and_completes_it(): void
    {
        $this->wizard(3)->call('commitImport')->assertSet('step', 4);

        $progress = Progress::query()->where('recipient_id', 9)->first();
        $this->assertNotNull($progress);
        $this->assertTrue($progress->isCompleted());
        $this->assertSame(3, $progress->current);
        $this->assertSame(3, $progress->total);
        $this->assertStringContainsString('Importing', $progress->label);
        $this->assertSame('3 rows imported', $progress->message);
    }

    public function test_a_partial_import_says_how_many_failed(): void
    {
        $this->wizard(4, 1)->call('commitImport');

        $progress = Progress::query()->where('recipient_id', 9)->first();
        $this->assertTrue($progress->isCompleted());
        $this->assertSame('3 imported, 1 failed', $progress->message);
    }

    public function test_an_import_still_works_when_progress_cannot_be_written(): void
    {
        Schema::drop('architect_progress');

        $this->wizard(2)->call('commitImport')->assertSet('step', 4);

        $this->assertCount(2, ProgressImportModel::$created);
    }

    public function test_rows_skipped_as_duplicates_are_not_counted_in_the_total(): void
    {
        [$definition, $columns] = $this->definition();
        $rows = $this->rows(5);
        $rows[1]['duplicate'] = true;
        $rows[3]['duplicate'] = true;
        $last = null;

        app(ImportProcessor::class)->commit($definition, $rows, $columns, 'w.csv', 1, true, '', function (int $done, int $total) use (&$last): void {
            $last = [$done, $total];
        });

        $this->assertSame([3, 3], $last);
    }
}

/** The wizard already at its confirm step with parsed rows, so commitImport() can be exercised without uploading a file. */
final class PresetImportWizard extends ImportWizard
{
    /** @var list<array<string, mixed>> */
    public static array $rows = [];

    public static int $invalid = 0;

    public function mount(): void
    {
        $this->definitionClass = ProgressImportDefinition::class;
        $this->parsedRows = self::$rows;
        $this->validCount = count(self::$rows) - self::$invalid;
        $this->invalidCount = self::$invalid;
        $this->step = 3;
    }
}

final class ProgressImportDefinition implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Widgets')
            ->model(ProgressImportModel::class)
            ->permissions(read: 'w.read', create: 'w.create', modify: 'w.modify', remove: 'w.remove')
            ->column(Column::make('name'))
            ->importable(columns: ['name'], permission: 'w.create', allowPartialImport: true)
            ->build();
    }
}

final class ProgressImportModel implements ArchitectDataModel
{
    /** @var list<array<string, mixed>> */
    public static array $created = [];

    public function forList(QueryContext $context): LengthAwarePaginator
    {
        return new ConcretePaginator([], 0, 15);
    }

    public function forForm(int $id): ?array
    {
        return null;
    }

    public function create(array $input): int
    {
        self::$created[] = $input;

        return count(self::$created);
    }

    public function modify(int $id, array $input): void {}

    public function archive(int $id, ?string $reason = null): void {}

    public function restore(int $id): void {}

    public function delete(int $id, ?string $reason = null): void {}

    public function canActOn(Model $user, int $id): bool
    {
        return true;
    }

    public function modelClass(): string
    {
        return Model::class;
    }
}
