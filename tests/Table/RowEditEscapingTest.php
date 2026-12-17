<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderModel;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/**
 * A row's values are handed to Alpine inside an HTML attribute. The browser decodes entities in an attribute before
 * Alpine reads it, so text such as `&quot;` stored in a cell must not turn back into a quote that ends the JS string.
 */
final class RowEditEscapingTest extends AccessTestCase
{
    private const PAYLOAD = '&quot;);window.pwned=1;//&#39;<b>';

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

        GovOrder::create(['name' => self::PAYLOAD, 'amount' => 10]);
    }

    public function test_row_edit_values_survive_attribute_decoding_as_the_same_json(): void
    {
        $html = Livewire::test(Engine::class, ['definitionClass' => RowModeOrderTable::class])->html();

        preg_match_all("/@click(?:\\.self)?='[^']*rowEdit\\.start\\(1, ([^']*)\\)'/", $html, $matches);

        $this->assertNotEmpty($matches[1]);

        foreach ($matches[1] as $attributeText) {
            // What the browser hands Alpine: the attribute with its entities decoded.
            $decoded = html_entity_decode($attributeText, ENT_QUOTES | ENT_HTML5);

            $this->assertSame(self::PAYLOAD, json_decode($decoded, true, flags: JSON_THROW_ON_ERROR)['name']);
        }
    }
}

/** Two fields that refer to each other, so a click opens the whole row for editing. */
final class RowModeOrderTable implements ProvidesTableDefinition
{
    public static function definition(): ArchitectTableDefinition
    {
        return TableBuilder::make()
            ->title('Orders')
            ->model(GovOrderModel::class)
            ->permissions(read: 'orders.read', create: 'orders.create', modify: 'orders.modify', remove: 'orders.remove')
            ->column(Column::make('name')->label('Name')->type('text')->rules('required|string|required_with:amount'))
            ->column(Column::make('amount')->label('Amount')->type('number')->rules('required|integer|required_with:name'))
            ->formMode(create: 'slide-over', modify: 'inline')
            ->paginate(10)
            ->build();
    }
}
