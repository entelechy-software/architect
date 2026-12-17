<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Table;

use Entelechy\Architect\Table\Livewire\Engine;
use Entelechy\Architect\Table\Livewire\FormPanel;
use Entelechy\Architect\Tests\Access\AccessTestCase;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrder;
use Entelechy\Architect\Tests\Fixtures\Access\GovOrderTable;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

/** Names and ids of the table's surrounding controls: the form panel's title and the toolbar's filter button. */
final class TableChromeNamesTest extends AccessTestCase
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

        GovOrder::create(['name' => 'First', 'amount' => 10]);
    }

    public function test_a_closed_form_panel_renders_no_empty_heading(): void
    {
        $html = Livewire::test(FormPanel::class, ['definitionClass' => GovOrderTable::class])->html();

        $this->assertDoesNotMatchRegularExpression('/<h2 class="arch-panel__title"[^>]*>\s*<\/h2>/', $html);
    }

    public function test_each_form_panel_titles_its_dialog_with_its_own_heading(): void
    {
        $ids = [];

        foreach ([1, 2] as $_) {
            $html = Livewire::test(FormPanel::class, ['definitionClass' => GovOrderTable::class])
                ->call('openCreate', GovOrderTable::class)
                ->html();

            $this->assertSame(1, preg_match('/<h2 class="arch-panel__title" id="([^"]+)">\s*\S/', $html, $heading), 'an open panel has a titled heading');
            $this->assertStringContainsString('aria-labelledby="'.$heading[1].'"', $html);
            $ids[] = $heading[1];
        }

        $this->assertNotSame($ids[0], $ids[1], 'two tables on one page must not share the title id');
    }

    public function test_the_filter_button_has_a_name(): void
    {
        $html = Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])->html();

        $this->assertMatchesRegularExpression('/<button[^>]*aria-label="Filters"[^>]*@click="openFilters\(\)"/', $html);

        $filtered = Livewire::test(Engine::class, ['definitionClass' => GovOrderTable::class])
            ->set('includeArchived', true)
            ->set('filters', ['name' => 'First'])
            ->html();

        $this->assertStringContainsString('aria-label="Filters, 1 active"', $filtered);
    }
}
