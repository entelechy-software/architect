<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Interactive\Livewire\SortableList;
use Entelechy\Architect\Interactive\Sortable\SortableBuilder;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\GenericUser;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;
use stdClass;

class SortableTest extends InteractiveTestCase
{
    /** @return array{0: InteractiveItem, 1: InteractiveItem, 2: InteractiveItem, 3: InteractiveItem} */
    private function four(): array
    {
        return [
            $this->item('A', ['sort_order' => 1]),
            $this->item('B', ['sort_order' => 2]),
            $this->item('C', ['sort_order' => 3]),
            $this->item('D', ['sort_order' => 4]),
        ];
    }

    private function sortable(): SortableBuilder
    {
        return Architect::sortable(InteractiveItem::class);
    }

    public function test_it_needs_a_model_class_and_a_sane_column_name(): void
    {
        foreach ([
            fn () => Architect::sortable('Nope\\Missing'),
            fn () => Architect::sortable(stdClass::class),
            fn () => $this->sortable()->orderColumn('a; DROP TABLE x'),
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
        $base = $this->sortable();
        $configured = $base->orderColumn('position')->disabled()->handle(false);

        $this->assertSame('sort_order', $base->getOrderColumn());
        $this->assertFalse($base->isDisabled());
        $this->assertTrue($base->hasHandle());
        $this->assertSame('position', $configured->getOrderColumn());
    }

    public function test_records_come_back_in_order_with_unpositioned_rows_last(): void
    {
        $this->item('Last');
        $this->item('Two', ['sort_order' => 2]);
        $this->item('One', ['sort_order' => 1]);

        $this->assertSame(['One', 'Two', 'Last'], $this->sortable()->records()->pluck('name')->all());
    }

    public function test_reorder_saves_the_new_positions(): void
    {
        [$a, $b, $c, $d] = $this->four();

        $this->assertTrue($this->sortable()->reorder([$d->id, $a->id, $c->id, $b->id]));

        $this->assertSame(['D', 'A', 'C', 'B'], $this->namesInOrder());
        $this->assertSame([1, 2, 3, 4], InteractiveItem::orderBy('sort_order')->pluck('sort_order')->all());
    }

    public function test_only_rows_whose_position_changed_are_written(): void
    {
        [$a, $b, $c, $d] = $this->four();
        DB::enableQueryLog();

        $this->sortable()->reorder([$a->id, $b->id, $d->id, $c->id]);

        $updates = array_values(array_filter(DB::getQueryLog(), fn (array $q): bool => stripos($q['query'], 'update') === 0));
        $this->assertCount(1, $updates, 'one UPDATE for the whole change');
        $this->assertSame([$d->id, $c->id, $d->id, $c->id], array_slice($updates[0]['bindings'], 0, 4));
        $this->assertSame(3, InteractiveItem::find($d->id)->sort_order);
        $this->assertSame(1, InteractiveItem::find($a->id)->sort_order);
    }

    public function test_an_unchanged_order_writes_nothing(): void
    {
        [$a, $b, $c, $d] = $this->four();
        DB::enableQueryLog();

        $this->assertTrue($this->sortable()->reorder([$a->id, $b->id, $c->id, $d->id]));

        $this->assertSame([], array_filter(DB::getQueryLog(), fn (array $q): bool => stripos($q['query'], 'update') === 0));
    }

    public function test_it_does_not_touch_updated_at_or_fire_model_events(): void
    {
        [$a, $b] = $this->four();
        $fired = 0;
        InteractiveItem::updated(function () use (&$fired): void {
            $fired++;
        });
        $before = InteractiveItem::find($a->id)->updated_at;
        $this->travel(5)->minutes();

        $this->sortable()->reorder([$b->id, $a->id, ...InteractiveItem::whereNotIn('id', [$a->id, $b->id])->pluck('id')->all()]);

        $this->assertSame(0, $fired);
        $this->assertTrue($before->equalTo(InteractiveItem::find($a->id)->updated_at));
    }

    public function test_unpositioned_rows_get_positions_on_the_first_reorder(): void
    {
        $x = $this->item('X');
        $y = $this->item('Y');

        $this->assertTrue($this->sortable()->reorder([$y->id, $x->id]));

        $this->assertSame(['Y', 'X'], $this->namesInOrder());
        $this->assertSame(1, InteractiveItem::find($y->id)->sort_order);
    }

    public function test_start_at_and_a_custom_column(): void
    {
        $a = $this->item('A');
        $b = $this->item('B');

        $this->sortable()->orderColumn('parent_id')->startAt(10)->reorder([$b->id, $a->id]);

        $this->assertSame(10, InteractiveItem::find($b->id)->parent_id);
        $this->assertSame(11, InteractiveItem::find($a->id)->parent_id);
    }

    public function test_a_stale_or_forged_order_is_refused_and_writes_nothing(): void
    {
        [$a, $b, $c, $d] = $this->four();
        $outsider = $this->item('Outsider', ['sort_order' => 9]);

        foreach ([
            [$a->id, $b->id, $c->id],
            [$a->id, $b->id, $c->id, $d->id, $outsider->id],
            [$a->id, $a->id, $b->id, $c->id],
            [$a->id, $b->id, $c->id, 9999],
            [],
        ] as $ids) {
            $this->assertFalse($this->sortable()->scoped(fn (Builder $q) => $q->where('sort_order', '<', 9))->reorder($ids));
        }

        $this->assertSame(['A', 'B', 'C', 'D', 'Outsider'], $this->namesInOrder());
    }

    public function test_non_scalar_ids_are_rejected(): void
    {
        $this->four();

        $this->expectException(InvalidArgumentException::class);
        $this->sortable()->reorder([['x']]);
    }

    public function test_scoping_limits_what_is_shown_and_what_can_move(): void
    {
        $a = $this->item('A', ['parent_id' => 1, 'sort_order' => 1]);
        $b = $this->item('B', ['parent_id' => 1, 'sort_order' => 2]);
        $other = $this->item('Other', ['parent_id' => 2, 'sort_order' => 1]);

        $sortable = $this->sortable()->scoped(fn (Builder $q) => $q->where('parent_id', 1));

        $this->assertSame(['A', 'B'], $sortable->records()->pluck('name')->all());
        $this->assertTrue($sortable->reorder([$b->id, $a->id]));
        $this->assertSame(1, InteractiveItem::find($other->id)->sort_order, 'rows outside the scope are untouched');
        $this->assertFalse($sortable->reorder([$b->id, $other->id]));
    }

    public function test_on_reordered_receives_the_ordered_ids_after_saving(): void
    {
        [$a, $b] = $this->four();
        $seen = null;

        $this->sortable()->onReordered(function (array $ids) use (&$seen): void {
            $seen = $ids;
        })->reorder([$b->id, $a->id, 3, 4]);

        $this->assertSame([$b->id, $a->id, 3, 4], $seen);
    }

    public function test_disabled_lists_refuse_to_reorder(): void
    {
        [$a, $b, $c, $d] = $this->four();

        $this->assertFalse($this->sortable()->disabled()->reorder([$d->id, $c->id, $b->id, $a->id]));
        $this->assertSame(['A', 'B', 'C', 'D'], $this->namesInOrder());
    }

    public function test_authorization_by_closure_and_by_gate(): void
    {
        [$a, $b, $c, $d] = $this->four();
        $order = [$d->id, $c->id, $b->id, $a->id];

        try {
            $this->sortable()->authorize(fn () => false)->reorder($order);
            $this->fail('Expected an AuthorizationException.');
        } catch (AuthorizationException) {
            $this->addToAssertionCount(1);
        }

        $this->assertFalse($this->sortable()->authorize(fn () => false)->isEditable());

        Gate::define('reorder-items', fn ($user) => $user->id === 7);

        $this->actingAs(new GenericUser(['id' => 1]));
        $this->assertFalse($this->sortable()->authorize('reorder-items')->canInteract());

        $this->actingAs(new GenericUser(['id' => 7]));
        $this->assertTrue($this->sortable()->authorize('reorder-items')->reorder($order));
        $this->assertSame(['D', 'C', 'B', 'A'], $this->namesInOrder());
    }

    public function test_a_gate_ability_denies_guests(): void
    {
        Gate::define('reorder-items', fn ($user) => true);

        $this->assertFalse($this->sortable()->authorize('reorder-items')->canInteract());
    }

    public function test_the_payload_round_trips_closures_and_is_not_readable(): void
    {
        $this->four();
        $parent = 1;
        $sortable = $this->sortable()
            ->scoped(fn (Builder $q) => $q->where('sort_order', '>', $parent))
            ->label(fn ($record) => strtolower($record->name))
            ->description('stage');

        $payload = $sortable->toPayload();
        $restored = SortableBuilder::fromPayload($payload);

        $this->assertStringNotContainsString('sort_order', $payload);
        $this->assertSame(['b', 'c', 'd'], $restored->records()->map(fn ($r) => $restored->labelFor($r))->all());
    }

    public function test_a_tampered_payload_is_rejected(): void
    {
        $this->expectException(LogicException::class);
        SortableBuilder::fromPayload(substr($this->sortable()->toPayload(), 0, -4).'AAAA');
    }

    public function test_two_look_alike_closures_on_one_line_are_refused_rather_than_silently_merged(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('own line');

        $this->sortable()->label(fn ($r) => 'a')->description(fn ($r) => 'b')->toPayload();
    }

    public function test_a_closure_that_cannot_be_serialised_explains_why(): void
    {
        $pdo = new \PDO('sqlite::memory:');

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('cannot be serialised');
        ClosurePayload::encode(['x' => function () use ($pdo) {
            return $pdo;
        }]);
    }

    public function test_it_renders_rows_with_handles_and_labels(): void
    {
        $this->four();

        $html = (string) $this->sortable()
            ->label(fn ($r) => "Item {$r->name}")
            ->description(fn ($r) => "desc {$r->name}")
            ->ariaLabel('Categories');

        $this->assertStringContainsString('Item A', $html);
        $this->assertStringContainsString('desc D', $html);
        $this->assertStringContainsString('aria-label="Categories"', $html);
        $this->assertSame(4, substr_count($html, 'data-sortable-id="'));
        $this->assertSame(4, substr_count($html, 'class="arch-sortable__handle"'));
        $this->assertStringContainsString('architectSortable', $html);
        $this->assertLessThan(strpos($html, 'Item B'), strpos($html, 'Item A'));
    }

    public function test_without_a_handle_the_whole_row_is_the_handle(): void
    {
        $this->four();

        $html = (string) $this->sortable()->handle(false);

        $this->assertStringNotContainsString('arch-sortable__handle"', $html);
        $this->assertSame(4, substr_count($html, 'tabindex="0" data-sortable-handle'));
    }

    public function test_read_only_lists_render_no_handles(): void
    {
        $this->four();

        $html = (string) $this->sortable()->authorize(fn () => false);

        $this->assertStringNotContainsString('data-sortable-handle', $html);
        $this->assertStringContainsString('data-readonly="true"', $html);
        $this->assertStringContainsString('A', $html);
    }

    public function test_an_empty_list_says_so(): void
    {
        $this->assertStringContainsString('Nothing to show.', (string) $this->sortable());
    }

    public function test_labels_are_escaped(): void
    {
        $this->item('<script>alert(1)</script>', ['sort_order' => 1]);

        $html = (string) $this->sortable();

        $this->assertStringNotContainsString('<script>alert(1)', $html);
    }

    public function test_the_livewire_component_saves_and_reports(): void
    {
        [$a, $b, $c, $d] = $this->four();
        $payload = $this->sortable()->toPayload();

        Livewire::test(SortableList::class, ['payload' => $this->sortable()->name('checklist')->toPayload()])
            ->assertSee('A')
            ->call('reorder', [$d->id, $c->id, $b->id, $a->id])
            ->assertReturned(true)
            ->assertDispatched('architect:sortable:reordered', ids: [$d->id, $c->id, $b->id, $a->id], model: InteractiveItem::class, name: 'checklist');

        $this->assertSame(['D', 'C', 'B', 'A'], $this->namesInOrder());
    }

    public function test_the_livewire_component_refuses_a_stale_order_and_tells_the_user(): void
    {
        app('translator')->addLines([
            'architect.interactive_list_refreshed' => 'The list changed, so it was refreshed. Try again.',
        ], 'en', 'architect');

        [$a, $b] = $this->four();

        Livewire::test(SortableList::class, ['payload' => $this->sortable()->toPayload()])
            ->call('reorder', [$b->id, $a->id])
            ->assertReturned(false)
            ->assertDispatched('architect:toast:show', fn (string $event, array $params): bool => $params['toast']['severity'] === 'warning' && str_contains($params['toast']['message'], 'list changed'));

        $this->assertSame(['A', 'B', 'C', 'D'], $this->namesInOrder());
    }

    public function test_the_livewire_component_refuses_unauthorised_users(): void
    {
        [$a, $b, $c, $d] = $this->four();

        Livewire::test(SortableList::class, ['payload' => $this->sortable()->authorize(fn () => false)->toPayload()])
            ->call('reorder', [$d->id, $c->id, $b->id, $a->id])
            ->assertReturned(false)
            ->assertDispatched('architect:unauthorized');

        $this->assertSame(['A', 'B', 'C', 'D'], $this->namesInOrder());
    }

    public function test_the_payload_property_cannot_be_changed_from_the_browser(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(SortableList::class, ['payload' => $this->sortable()->toPayload()])->set('payload', 'x');
    }
}
