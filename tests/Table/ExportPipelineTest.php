<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Export\CsvStreamExporter;
use Entelechy\Architect\Table\Export\ExcelExporter;
use Entelechy\Architect\Table\Export\ExportData;
use Entelechy\Architect\Table\Export\ExportWriter;
use Entelechy\Architect\Table\Export\HtmlExporter;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\AccUser;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\ExcelServiceProvider;

final class ExportPipelineTest extends AccessTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('gov_orders', function ($table): void {
            $table->id();
            $table->string('name');
            $table->integer('amount')->default(0);
            $table->timestamps();
            $table->softDeletes();
        });

        foreach ([['Alpha', 10], ['Bravo', 20], ['Charlie', 300], ['Delta', 40]] as [$name, $amount]) {
            GovOrder::create(['name' => $name, 'amount' => $amount]);
        }
    }

    protected function getPackageProviders($app): array
    {
        return [...parent::getPackageProviders($app), ExcelServiceProvider::class];
    }

    private function context(array $filters = []): QueryContext
    {
        return new QueryContext(search: '', filters: $filters, sortColumn: 'id', sortDirection: 'asc', page: 1, perPage: 500, includeArchived: false, scope: []);
    }

    private function csv(ArchitectTableDefinition $def, ?array $ids = null, ?AccUser $user = null): array
    {
        ob_start();
        (new CsvStreamExporter)->stream($def, $this->context(), $ids, $user)->sendContent();

        return array_map('str_getcsv', array_filter(explode("\n", trim((string) ob_get_clean()))));
    }

    public function test_csv_has_a_header_and_the_rows_in_order(): void
    {
        $rows = $this->csv(GovOrderTable::definition());

        $this->assertSame(['ID', 'Name', 'Amount'], $rows[0]);
        $this->assertSame(['1', 'Alpha', '10'], $rows[1]);
        $this->assertCount(5, $rows);
    }

    public function test_chosen_rows_only(): void
    {
        $rows = $this->csv(GovOrderTable::definition(), [2, 4]);

        $this->assertSame(['Bravo', 'Delta'], array_column(array_slice($rows, 1), 1));
    }

    public function test_html_and_excel_have_the_same_rows_as_csv(): void
    {
        $def = GovOrderTable::definition();

        ob_start();
        (new HtmlExporter)->stream($def, $this->context(), null, null)->sendContent();
        $html = (string) ob_get_clean();
        $this->assertStringContainsString('<th>Name</th>', $html);
        $this->assertStringContainsString('<td>Charlie</td>', $html);
        $this->assertStringContainsString('<td>300</td>', $html);

        // The workbook itself is maatwebsite's job (and large for a test run); what matters is the sheet it is handed.
        $sheet = ExcelExporter::sheet(new ExportData($def, $this->context(), [1, 3], null, 100));
        $this->assertSame(['ID', 'Name', 'Amount'], $sheet->headings());
        $this->assertSame(['Alpha', 'Charlie'], array_column(iterator_to_array($sheet->generator(), false), 1));
    }

    public function test_the_row_policy_applies_to_every_format(): void
    {
        $def = GovExportPolicyTable::definition();
        $user = AccUser::create(['name' => 'Viewer', 'role' => 'viewer']);

        $names = array_column(array_slice($this->csv($def, null, $user), 1), 1);
        $this->assertSame(['Alpha', 'Bravo', 'Delta'], $names, 'the large order is not viewable by a viewer');

        ob_start();
        (new HtmlExporter)->stream($def, $this->context(), null, $user)->sendContent();
        $html = (string) ob_get_clean();
        $this->assertStringNotContainsString('Charlie', $html);

        $sheet = ExcelExporter::sheet(new ExportData($def, $this->context(), null, $user, 100));
        $this->assertSame(['Alpha', 'Bravo', 'Delta'], array_column(iterator_to_array($sheet->generator(), false), 1));
    }

    public function test_the_cap_is_applied_and_html_says_so(): void
    {
        $data = new ExportData(GovOrderTable::definition(), $this->context(), null, null, 2);
        $out = fopen('php://memory', 'w+');
        ExportWriter::html($out, $data, GovOrderTable::definition());
        rewind($out);
        $html = (string) stream_get_contents($out);

        $this->assertStringContainsString('Output truncated at 2 rows.', $html);
        $this->assertSame(2, $data->written);
        $this->assertStringNotContainsString('Charlie', $html);
    }

    public function test_lines_hold_plain_values_in_column_order(): void
    {
        $data = new ExportData(GovOrderTable::definition(), $this->context(), null, null, 10);

        $this->assertSame([1, 'Alpha', 10], iterator_to_array($data->lines(), false)[0]);
        $this->assertSame(['ID', 'Name', 'Amount'], $data->headings());
    }

    public function test_file_names_come_from_the_title(): void
    {
        $this->assertMatchesRegularExpression('/^orders-\d{8}-\d{6}\.csv$/', ExportWriter::filename(GovOrderTable::definition(), 'csv'));
    }
}

final class GovExportPolicyTable extends GovOrderTable
{
    public static function definition(): ArchitectTableDefinition
    {
        return self::builder()->policy(GovExportOrderPolicy::class)->build();
    }
}

final class GovExportOrderPolicy
{
    public function viewAny(?AccUser $user): bool
    {
        return true;
    }

    public function view(?AccUser $user, GovOrder $order): bool
    {
        return $user?->role !== 'viewer' || $order->amount < 100;
    }

    public function update(?AccUser $user, GovOrder $order): bool
    {
        return true;
    }

    public function delete(?AccUser $user, GovOrder $order): bool
    {
        return true;
    }

    public function create(?AccUser $user): bool
    {
        return true;
    }
}
