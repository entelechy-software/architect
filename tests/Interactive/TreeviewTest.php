<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Interactive\Livewire\TreeView;
use Entelechy\Architect\Interactive\Treeview\TreeviewBuilder;
use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use stdClass;

class TreeviewTest extends InteractiveTestCase
{
    /** @return array<string, InteractiveItem> */
    private function categories(): array
    {
        $c = [];
        $c['electronics'] = $this->item('Electronics');
        $c['phones'] = $this->item('Phones', ['parent_id' => $c['electronics']->id]);
        $c['android'] = $this->item('Android', ['parent_id' => $c['phones']->id]);
        $c['laptops'] = $this->item('Laptops', ['parent_id' => $c['electronics']->id]);
        $c['books'] = $this->item('Books');

        return $c;
    }

    private function tree(): TreeviewBuilder
    {
        return Architect::treeview(InteractiveItem::class);
    }

    /** @return list<string> */
    private function labels(TreeviewBuilder $tree): array
    {
        return array_map(fn (array $node): string => str_repeat('-', $node['depth']).$node['label'], $tree->nodes());
    }

    public function test_it_needs_a_model_class_and_sane_arguments(): void
    {
        foreach ([
            fn () => Architect::treeview('Nope\\Missing'),
            fn () => Architect::treeview(stdClass::class),
            fn () => $this->tree()->parentColumn('a b'),
            fn () => $this->tree()->orderBy('name', 'sideways'),
            fn () => $this->tree()->orderBy('na;me'),
            fn () => $this->tree()->maxDepth(0),
            fn () => $this->tree()->maxDepth(500),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = $this->tree();
        $configured = $base->expandedByDefault()->controls()->name('cats');

        $this->assertFalse($base->isExpandedByDefault());
        $this->assertFalse($base->hasControls());
        $this->assertNull($base->getName());
        $this->assertTrue($configured->isExpandedByDefault());
    }

    public function test_nodes_come_depth_first_with_parents_before_children(): void
    {
        $this->categories();

        $this->assertSame(['Electronics', '-Phones', '--Android', '-Laptops', 'Books'], $this->labels($this->tree()));
    }

    public function test_depth_parent_position_and_set_size_are_reported(): void
    {
        $c = $this->categories();

        $nodes = collect($this->tree()->nodes())->keyBy('label');

        $this->assertNull($nodes['Electronics']['parent']);
        $this->assertSame((string) $c['electronics']->id, $nodes['Phones']['parent']);
        $this->assertSame(2, $nodes['Android']['depth']);
        $this->assertSame([1, 2], [$nodes['Electronics']['position'], $nodes['Books']['position']]);
        $this->assertSame(2, $nodes['Books']['size']);
        $this->assertSame([1, 2], [$nodes['Phones']['position'], $nodes['Laptops']['position']]);
        $this->assertTrue($nodes['Phones']['hasChildren']);
        $this->assertFalse($nodes['Android']['hasChildren']);
    }

    public function test_only_the_top_level_is_visible_by_default(): void
    {
        $this->categories();

        $visible = collect($this->tree()->nodes())->where('visible', true)->pluck('label')->all();

        $this->assertSame(['Electronics', 'Books'], $visible);
        $this->assertFalse(collect($this->tree()->nodes())->firstWhere('label', 'Electronics')['expanded']);
    }

    public function test_expanded_by_default_opens_every_branch(): void
    {
        $this->categories();

        $nodes = collect($this->tree()->expandedByDefault()->nodes());

        $this->assertCount(5, $nodes->where('visible', true));
        $this->assertTrue($nodes->firstWhere('label', 'Phones')['expanded']);
        $this->assertFalse($nodes->firstWhere('label', 'Android')['expanded'], 'a leaf is never expanded');
    }

    public function test_the_selected_node_is_marked_and_its_ancestors_start_open(): void
    {
        $c = $this->categories();

        $nodes = collect($this->tree()->selected($c['android']->id)->nodes());

        $this->assertTrue($nodes->firstWhere('label', 'Android')['selected']);
        $this->assertTrue($nodes->firstWhere('label', 'Android')['visible']);
        $this->assertTrue($nodes->firstWhere('label', 'Phones')['expanded']);
        $this->assertTrue($nodes->firstWhere('label', 'Electronics')['expanded']);
        $this->assertFalse($nodes->firstWhere('label', 'Laptops')['expanded']);
        $this->assertTrue($nodes->firstWhere('label', 'Laptops')['visible'], 'siblings of an open branch show');
    }

    public function test_a_selected_key_that_does_not_exist_is_ignored(): void
    {
        $this->categories();

        $nodes = collect($this->tree()->selected(99999)->nodes());

        $this->assertCount(0, $nodes->where('selected', true));
    }

    public function test_siblings_follow_the_order_and_default_to_the_key(): void
    {
        $a = $this->item('Zed', ['sort_order' => 1]);
        $this->item('Alpha', ['sort_order' => 2]);
        $this->item('Kid-b', ['parent_id' => $a->id, 'sort_order' => 2]);
        $this->item('Kid-a', ['parent_id' => $a->id, 'sort_order' => 1]);

        $this->assertSame(['Zed', '-Kid-b', '-Kid-a', 'Alpha'], $this->labels($this->tree()));
        $this->assertSame(['Zed', '-Kid-a', '-Kid-b', 'Alpha'], $this->labels($this->tree()->orderBy('sort_order')));
        $this->assertSame(['Alpha', 'Zed', '-Kid-a', '-Kid-b'], $this->labels($this->tree()->orderBy('name')));
        $this->assertSame(['Zed', '-Kid-b', '-Kid-a', 'Alpha'], $this->labels($this->tree()->orderBy('name', 'desc')));
    }

    public function test_a_record_whose_parent_is_out_of_scope_becomes_a_root(): void
    {
        $c = $this->categories();

        $tree = $this->tree()->scoped(fn (Builder $q) => $q->where('name', '!=', 'Electronics'));

        $this->assertSame(['Phones', '-Android', 'Laptops', 'Books'], $this->labels($tree));
        $this->assertNull(collect($tree->nodes())->firstWhere('label', 'Phones')['parent']);
        $this->assertNotNull($c['phones']->id);
    }

    public function test_a_record_pointing_at_a_missing_parent_becomes_a_root(): void
    {
        $this->item('Orphan', ['parent_id' => 9999]);

        $this->assertSame(['Orphan'], $this->labels($this->tree()));
    }

    public function test_records_in_a_loop_are_not_shown_and_do_not_hang(): void
    {
        $a = $this->item('A');
        $b = $this->item('B', ['parent_id' => $a->id]);
        $a->update(['parent_id' => $b->id]);
        $self = $this->item('Self');
        $self->update(['parent_id' => $self->id]);
        $this->item('Fine');

        $this->assertSame(['Fine'], $this->labels($this->tree()));
    }

    public function test_max_depth_leaves_out_deeper_levels_and_makes_the_last_a_leaf(): void
    {
        $this->categories();

        $tree = $this->tree()->maxDepth(2);
        $nodes = collect($tree->nodes());

        $this->assertSame(['Electronics', '-Phones', '-Laptops', 'Books'], $this->labels($tree));
        $this->assertFalse($nodes->firstWhere('label', 'Phones')['hasChildren']);
    }

    public function test_scoping_applies_to_the_tree(): void
    {
        $this->categories();

        $this->assertSame(['Books'], $this->labels($this->tree()->scoped(fn (Builder $q) => $q->where('name', 'Books'))));
    }

    public function test_label_icon_and_badge_can_be_attributes_or_closures(): void
    {
        $this->item('Docs', ['note' => '12', 'stage' => 'fas fa-folder']);

        $nodes = $this->tree()
            ->label(fn ($r) => strtoupper($r->name))
            ->icon('stage')
            ->badge(fn ($r) => $r->note.' files')
            ->nodes();

        $this->assertSame('DOCS', $nodes[0]['label']);
        $this->assertSame('fas fa-folder', $nodes[0]['icon']);
        $this->assertSame('12 files', $nodes[0]['badge']);
    }

    public function test_a_node_with_no_label_falls_back_to_its_key(): void
    {
        $record = $this->item('x');
        $record->forceFill(['name' => ''])->save();

        $this->assertSame((string) $record->id, $this->tree()->nodes()[0]['label']);
    }

    public function test_select_runs_the_callback_for_a_record_in_scope(): void
    {
        $c = $this->categories();
        $seen = null;

        $result = null;
        $found = $this->tree()->onSelect(function ($record) use (&$seen) {
            $seen = $record->name;

            return 'done';
        })->select($c['phones']->id, $result);

        $this->assertTrue($found);
        $this->assertSame('Phones', $seen);
        $this->assertSame('done', $result);
    }

    public function test_select_refuses_a_record_outside_the_scope_without_calling_back(): void
    {
        $c = $this->categories();
        $calls = 0;

        $found = $this->tree()
            ->scoped(fn (Builder $q) => $q->where('name', 'Books'))
            ->onSelect(function () use (&$calls) {
                $calls++;
            })
            ->select($c['phones']->id);

        $this->assertFalse($found);
        $this->assertSame(0, $calls);
        $this->assertFalse($this->tree()->select(99999));
    }

    public function test_the_payload_round_trips_closures(): void
    {
        $c = $this->categories();
        $suffix = '!';

        $restored = TreeviewBuilder::fromPayload($this->tree()
            ->label(fn ($r) => $r->name.$suffix)
            ->scoped(fn (Builder $q) => $q->where('name', '!=', 'Books'))
            ->onSelect(fn () => 'ok')
            ->orderBy('name', 'desc')
            ->expandedByDefault()
            ->selected($c['android']->id)
            ->maxDepth(3)
            ->toPayload());

        $this->assertSame(['Electronics!', '-Phones!', '--Android!', '-Laptops!'], array_map(fn ($n) => str_repeat('-', $n['depth']).$n['label'], $restored->nodes()));
        $this->assertTrue($restored->hasSelectHandler());
        $this->assertTrue($restored->select($c['phones']->id));
    }

    public function test_it_renders_an_aria_tree_with_levels_and_expanded_state(): void
    {
        $this->categories();

        $html = (string) $this->tree()->ariaLabel('Categories')->name('cats');

        $this->assertStringContainsString('role="tree"', $html);
        $this->assertStringContainsString('aria-label="Categories"', $html);
        $this->assertSame(5, substr_count($html, 'role="treeitem"'));
        $this->assertSame(2, substr_count($html, 'aria-expanded="false"'));
        $this->assertStringContainsString('aria-level="3"', $html);
        $this->assertSame(3, preg_match_all('/\shidden\s*>/', $html), 'collapsed branches start hidden');
        $this->assertSame(1, substr_count($html, 'tabindex="0"'), 'one row is reachable with Tab');
        $this->assertStringContainsString('wire:ignore', $html);
        $this->assertStringContainsString('architectTreeview', $html);
        $this->assertStringContainsString(':count visible nodes', $html);
    }

    public function test_a_selected_node_is_the_tab_stop(): void
    {
        $c = $this->categories();

        $html = (string) $this->tree()->selected($c['laptops']->id);

        $this->assertMatchesRegularExpression('/data-tree-id="'.$c['laptops']->id.'"[^>]*aria-selected="true"[^>]*tabindex="0"/s', $html);
    }

    public function test_controls_are_only_rendered_when_asked_for(): void
    {
        $this->categories();

        $this->assertStringNotContainsString('Expand all', (string) $this->tree());
        $this->assertStringContainsString('Expand all', (string) $this->tree()->controls());
    }

    public function test_an_empty_tree_says_so(): void
    {
        $this->assertStringContainsString('Nothing to show.', (string) $this->tree());
        $this->assertStringContainsString('role="status" aria-live="polite"', (string) $this->tree());
        $this->assertStringNotContainsString('Expand all', (string) $this->tree()->controls());
    }

    public function test_live_region_messages_allow_host_translation_overrides(): void
    {
        $this->categories();
        app('translator')->setLoaded([
            'architect' => ['architect' => ['test' => [
                'treeview_visible_count' => ':count currently visible',
                'treeview_empty' => 'This tree has no entries.',
            ]]],
        ]);
        app()->setLocale('test');

        $this->assertStringContainsString(':count currently visible', (string) $this->tree());
        $this->assertStringContainsString(
            'This tree has no entries.',
            (string) $this->tree()->scoped(fn (Builder $query) => $query->where('name', 'missing')),
        );
    }

    public function test_labels_are_escaped(): void
    {
        $this->item('<script>alert(1)</script>');
        $this->item('x" onmouseover="alert(1)');

        $html = (string) $this->tree()->badge('name');

        $this->assertStringNotContainsString('<script>alert(1)', $html);
        $this->assertStringNotContainsString('" onmouseover="', $html);
    }

    public function test_the_livewire_component_selects_and_redirects(): void
    {
        $c = $this->categories();
        $payload = $this->tree()->onSelect(fn ($record) => redirect('/categories/'.$record->id))->toPayload();

        Livewire::test(TreeView::class, ['payload' => $payload])
            ->assertSee('Electronics')
            ->call('select', (string) $c['phones']->id)
            ->assertReturned(true)
            ->assertRedirect('/categories/'.$c['phones']->id);
    }

    public function test_the_livewire_component_refuses_nodes_outside_the_scope(): void
    {
        $c = $this->categories();
        $payload = $this->tree()->scoped(fn (Builder $q) => $q->where('name', 'Books'))->onSelect(fn () => redirect('/x'))->toPayload();

        Livewire::test(TreeView::class, ['payload' => $payload])
            ->call('select', (string) $c['phones']->id)
            ->assertReturned(false)
            ->assertNoRedirect()
            ->assertDispatched('architect:toast:show');
    }

    public function test_the_livewire_component_reports_validation_and_authorisation_failures(): void
    {
        $c = $this->categories();

        Livewire::test(TreeView::class, ['payload' => $this->tree()->onSelect(function () {
            throw ValidationException::withMessages(['x' => 'Not today.']);
        })->toPayload()])
            ->call('select', (string) $c['phones']->id)
            ->assertReturned(false)
            ->assertDispatched('architect:toast:show', fn (string $e, array $p): bool => $p['toast']['message'] === 'Not today.');

        Livewire::test(TreeView::class, ['payload' => $this->tree()->onSelect(function () {
            throw new AuthorizationException;
        })->toPayload()])
            ->call('select', (string) $c['phones']->id)
            ->assertReturned(false)
            ->assertDispatched('architect:unauthorized');
    }

    public function test_the_component_does_not_rerender_state_the_browser_owns(): void
    {
        $this->categories();

        $this->assertStringContainsString('wire:ignore', Livewire::test(TreeView::class, ['payload' => $this->tree()->toPayload()])->html());
    }

    public function test_the_payload_property_is_locked(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(TreeView::class, ['payload' => $this->tree()->toPayload()])->set('payload', 'x');
    }
}
