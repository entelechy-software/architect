<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Interactive;

use Entelechy\Architect\Architect;
use Entelechy\Architect\Interactive\Kanban\KanbanBuilder;
use Entelechy\Architect\Interactive\Livewire\KanbanBoard;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Tests\Fixtures\Interactive\InteractiveItem;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use LogicException;
use stdClass;

class KanbanTest extends InteractiveTestCase
{
    private function board(): KanbanBuilder
    {
        return Architect::kanban(InteractiveItem::class)
            ->groupBy('stage')
            ->column('lead', 'Lead')
            ->column('qualified', 'Qualified')
            ->column('won', 'Won');
    }

    /** @return array<string, InteractiveItem> */
    private function deals(): array
    {
        return [
            'acme' => $this->item('Acme', ['stage' => 'lead', 'sort_order' => 1]),
            'globex' => $this->item('Globex', ['stage' => 'lead', 'sort_order' => 2]),
            'initech' => $this->item('Initech', ['stage' => 'qualified', 'sort_order' => 1]),
            'hooli' => $this->item('Hooli', ['stage' => 'won', 'sort_order' => 1]),
        ];
    }

    /** @return list<string> */
    private function column(string $stage): array
    {
        return InteractiveItem::where('stage', $stage)->orderBy('sort_order')->orderBy('id')->pluck('name')->all();
    }

    public function test_it_needs_a_model_class_valid_names_and_unique_columns(): void
    {
        foreach ([
            fn () => Architect::kanban('Nope\\Missing'),
            fn () => Architect::kanban(stdClass::class),
            fn () => $this->board()->groupBy('stage; --'),
            fn () => $this->board()->orderColumn('a b'),
            fn () => $this->board()->column('lead', 'Again'),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected an InvalidArgumentException.');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_a_board_needs_a_group_attribute_and_columns(): void
    {
        foreach ([
            fn () => Architect::kanban(InteractiveItem::class)->column('a', 'A')->board(),
            fn () => Architect::kanban(InteractiveItem::class)->groupBy('stage')->board(),
        ] as $attempt) {
            try {
                $attempt();
                $this->fail('Expected a LogicException.');
            } catch (LogicException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_the_builder_is_immutable(): void
    {
        $base = $this->board();
        $configured = $base->column('lost', 'Lost')->orderColumn('sort_order')->disabled();

        $this->assertCount(3, $base->getColumns());
        $this->assertCount(4, $configured->getColumns());
        $this->assertNull($base->getOrderColumn());
        $this->assertFalse($base->isDisabled());
    }

    public function test_direction_aware_keyboard_is_opt_in_and_survives_the_payload(): void
    {
        $base = $this->board();
        $enabled = $base->directionAwareKeyboard();

        $this->assertFalse($base->hasDirectionAwareKeyboard());
        $this->assertTrue(KanbanBuilder::fromPayload($enabled->toPayload())->hasDirectionAwareKeyboard());
        $this->assertFalse($enabled->directionAwareKeyboard(false)->hasDirectionAwareKeyboard());
        $legacy = ClosurePayload::decode($base->toPayload());
        unset($legacy['directionAwareKeyboard']);
        $this->assertFalse(KanbanBuilder::fromPayload(ClosurePayload::encode($legacy))->hasDirectionAwareKeyboard());
        $this->assertStringContainsString('directionAwareKeyboard: true', (string) $enabled);
        $this->assertStringContainsString('directionAwareKeyboard: false', (string) $base);
    }

    public function test_cards_are_grouped_into_the_declared_columns_in_order(): void
    {
        $this->deals();
        $this->item('Stray', ['stage' => 'archived']);
        $this->item('Unstaged');

        $board = $this->board()->orderColumn('sort_order')->board();

        $this->assertSame(['lead', 'qualified', 'won'], array_column($board, 'value'));
        $this->assertSame(['Lead', 'Qualified', 'Won'], array_column($board, 'label'));
        $this->assertSame(['Acme', 'Globex'], $board[0]['records']->pluck('name')->all());
        $this->assertSame(['Initech'], $board[1]['records']->pluck('name')->all());
        $this->assertSame(['Hooli'], $board[2]['records']->pluck('name')->all());
    }

    public function test_without_an_order_column_cards_are_listed_by_key(): void
    {
        $this->item('Second-created-first-listed', ['stage' => 'lead', 'sort_order' => 9]);
        $this->item('Other', ['stage' => 'lead', 'sort_order' => 1]);

        $this->assertSame(['Second-created-first-listed', 'Other'], $this->board()->board()[0]['records']->pluck('name')->all());
    }

    public function test_moving_a_card_updates_the_group_attribute_by_default(): void
    {
        $deals = $this->deals();

        $this->assertTrue($this->board()->move($deals['acme']->id, 'qualified'));

        $this->assertSame('qualified', $deals['acme']->fresh()->stage);
    }

    public function test_on_move_receives_the_record_and_both_columns_and_does_the_saving(): void
    {
        $deals = $this->deals();
        $seen = [];

        $moved = $this->board()->onMove(function ($deal, $stage, $from) use (&$seen) {
            $seen = [$deal->name, $stage, $from];
            $deal->update(['stage' => $stage, 'note' => 'moved by callback']);
        })->move($deals['acme']->id, 'won');

        $this->assertTrue($moved);
        $this->assertSame(['Acme', 'won', 'lead'], $seen);
        $this->assertSame('moved by callback', $deals['acme']->fresh()->note);
    }

    public function test_a_move_the_callback_refuses_changes_nothing(): void
    {
        $deals = $this->deals();

        $this->assertFalse($this->board()->onMove(fn () => false)->move($deals['acme']->id, 'won'));

        $this->assertSame('lead', $deals['acme']->fresh()->stage);
    }

    public function test_a_callback_that_did_not_really_move_the_card_counts_as_refused(): void
    {
        $deals = $this->deals();

        $this->assertFalse($this->board()->onMove(function () {
            // forgot to update
        })->move($deals['acme']->id, 'won'));

        $this->assertSame('lead', $deals['acme']->fresh()->stage);
    }

    public function test_an_exception_in_the_callback_rolls_back_the_card_order_too(): void
    {
        $deals = $this->deals();

        try {
            $this->board()->orderColumn('sort_order')->onMove(function ($deal, $stage) {
                $deal->update(['stage' => $stage]);

                throw new \RuntimeException('boom');
            })->move($deals['acme']->id, 'won', 0);
            $this->fail('Expected the exception to propagate.');
        } catch (\RuntimeException) {
            $this->addToAssertionCount(1);
        }

        $this->assertSame('lead', $deals['acme']->fresh()->stage, 'the update was rolled back');
    }

    public function test_unknown_cards_columns_and_out_of_scope_cards_are_refused(): void
    {
        $deals = $this->deals();
        $board = $this->board()->scoped(fn (Builder $q) => $q->where('name', '!=', 'Hooli'));

        $this->assertFalse($board->move(9999, 'won'));
        $this->assertFalse($board->move($deals['acme']->id, 'nonsense'));
        $this->assertFalse($board->move($deals['hooli']->id, 'lead'), 'outside the scope');
        $this->assertFalse($this->board()->move($this->item('Stray', ['stage' => 'archived'])->id, 'lead'), 'in no column');

        $this->assertSame('won', $deals['hooli']->fresh()->stage);
    }

    public function test_scope_limits_the_board(): void
    {
        $this->deals();

        $board = $this->board()->scoped(fn (Builder $q) => $q->where('name', 'Acme'))->board();

        $this->assertSame(['Acme'], $board[0]['records']->pluck('name')->all());
        $this->assertCount(0, $board[2]['records']);
    }

    public function test_with_an_order_column_the_card_lands_at_the_dropped_position(): void
    {
        $deals = $this->deals();
        $third = $this->item('Third', ['stage' => 'qualified', 'sort_order' => 2]);

        $this->assertTrue($this->board()->orderColumn('sort_order')->move($deals['acme']->id, 'qualified', 1));

        $this->assertSame(['Initech', 'Acme', 'Third'], $this->column('qualified'));
        $this->assertSame([1, 2, 3], InteractiveItem::where('stage', 'qualified')->orderBy('sort_order')->pluck('sort_order')->all());
        $this->assertSame(['Globex'], $this->column('lead'));
        $this->assertSame(3, $third->fresh()->sort_order, 'the card below was pushed down');
    }

    public function test_a_card_can_be_dropped_first_last_or_past_the_end(): void
    {
        $deals = $this->deals();
        $board = $this->board()->orderColumn('sort_order');

        $board->move($deals['hooli']->id, 'lead', 0);
        $this->assertSame(['Hooli', 'Acme', 'Globex'], $this->column('lead'));

        $board->move($deals['hooli']->id, 'lead', 2);
        $this->assertSame(['Acme', 'Globex', 'Hooli'], $this->column('lead'));

        $board->move($deals['acme']->id, 'lead', 99);
        $this->assertSame(['Globex', 'Hooli', 'Acme'], $this->column('lead'));

        $board->move($deals['acme']->id, 'lead', -5);
        $this->assertSame(['Acme', 'Globex', 'Hooli'], $this->column('lead'));
    }

    public function test_reordering_inside_a_column_does_not_call_on_move(): void
    {
        $deals = $this->deals();
        $calls = 0;

        $this->board()->orderColumn('sort_order')->onMove(function () use (&$calls) {
            $calls++;
        })->move($deals['globex']->id, 'lead', 0);

        $this->assertSame(0, $calls);
        $this->assertSame(['Globex', 'Acme'], $this->column('lead'));
    }

    public function test_without_an_order_column_a_same_column_drop_is_a_no_op(): void
    {
        $deals = $this->deals();

        $this->assertTrue($this->board()->move($deals['globex']->id, 'lead', 0));

        $this->assertSame(['Acme', 'Globex'], $this->column('lead'));
    }

    public function test_the_default_move_fires_model_events_but_ordering_does_not(): void
    {
        $deals = $this->deals();
        $updates = 0;
        InteractiveItem::updated(function () use (&$updates): void {
            $updates++;
        });

        $this->board()->orderColumn('sort_order')->move($deals['acme']->id, 'qualified', 0);

        $this->assertSame(1, $updates, 'only the card itself is saved through the model');
    }

    public function test_disabled_and_unauthorised_boards_refuse_to_move(): void
    {
        $deals = $this->deals();

        $this->assertFalse($this->board()->disabled()->move($deals['acme']->id, 'won'));
        $this->assertFalse($this->board()->disabled()->isEditable());

        $this->expectException(AuthorizationException::class);
        $this->board()->authorize(fn () => false)->move($deals['acme']->id, 'won');
    }

    public function test_the_payload_round_trips_closures(): void
    {
        $deals = $this->deals();
        $suffix = '!';
        $board = $this->board()
            ->cardTitle(fn ($deal) => $deal->name.$suffix)
            ->cardSubtitle('stage')
            ->onMove(function ($deal, $stage) {
                $deal->update(['stage' => $stage, 'note' => 'via payload']);
            });

        $restored = KanbanBuilder::fromPayload($board->toPayload());

        $this->assertSame('Acme!', $restored->titleFor($deals['acme']));
        $this->assertSame('lead', $restored->subtitleFor($deals['acme']));
        $this->assertTrue($restored->move($deals['acme']->id, 'won'));
        $this->assertSame('via payload', $deals['acme']->fresh()->note);
        $this->assertSame(['lead', 'qualified', 'won'], array_keys($restored->getColumns()));
    }

    public function test_it_renders_columns_counts_and_cards(): void
    {
        $this->deals();

        $html = (string) $this->board()->cardSubtitle('note')->ariaLabel('Pipeline');

        $this->assertStringContainsString('aria-label="Pipeline"', $html);
        $this->assertSame(3, substr_count($html, 'data-kanban-column="'));
        $this->assertSame(4, substr_count($html, 'data-kanban-id="'));
        $this->assertSame(4, substr_count($html, 'tabindex="0"'));
        $this->assertMatchesRegularExpression('/data-kanban-count>\s*2\s*</', $html);
        $this->assertStringContainsString('architectKanban', $html);
        $this->assertStringContainsString('No cards', $html);
    }

    public function test_a_read_only_board_has_no_focusable_cards(): void
    {
        $this->deals();

        $html = (string) $this->board()->authorize(fn () => false);

        $this->assertStringNotContainsString('tabindex="0"', $html);
        $this->assertStringContainsString('data-readonly="true"', $html);
        $this->assertStringContainsString('Acme', $html);
    }

    public function test_card_text_is_escaped(): void
    {
        $this->item('<img src=x onerror=alert(1)>', ['stage' => 'lead']);

        $html = (string) $this->board();

        $this->assertStringNotContainsString('<img src=x', $html);
    }

    public function test_the_livewire_component_moves_a_card_and_reports(): void
    {
        $deals = $this->deals();

        Livewire::test(KanbanBoard::class, ['payload' => $this->board()->name('pipeline')->toPayload()])
            ->assertSee('Acme')
            ->call('move', (string) $deals['acme']->id, 'won', 0)
            ->assertReturned(true)
            ->assertDispatched('architect:kanban:moved', column: 'won', name: 'pipeline');

        $this->assertSame('won', $deals['acme']->fresh()->stage);
    }

    public function test_the_livewire_component_refuses_and_tells_the_user(): void
    {
        $deals = $this->deals();

        Livewire::test(KanbanBoard::class, ['payload' => $this->board()->onMove(fn () => false)->toPayload()])
            ->call('move', (string) $deals['acme']->id, 'won', 0)
            ->assertReturned(false)
            ->assertDispatched('architect:toast:show');

        $this->assertSame('lead', $deals['acme']->fresh()->stage);
    }

    public function test_the_livewire_component_shows_a_validation_message_from_the_callback(): void
    {
        $deals = $this->deals();

        $payload = $this->board()->onMove(function () {
            throw ValidationException::withMessages(['stage' => 'A deal needs an amount before it can be won.']);
        })->toPayload();

        Livewire::test(KanbanBoard::class, ['payload' => $payload])
            ->call('move', (string) $deals['acme']->id, 'won', 0)
            ->assertReturned(false)
            ->assertDispatched('architect:toast:show', fn (string $event, array $params): bool => str_contains($params['toast']['message'], 'needs an amount'));
    }

    public function test_the_livewire_component_refuses_unauthorised_users(): void
    {
        $deals = $this->deals();

        Livewire::test(KanbanBoard::class, ['payload' => $this->board()->authorize(fn () => false)->toPayload()])
            ->call('move', (string) $deals['acme']->id, 'won', 0)
            ->assertReturned(false)
            ->assertDispatched('architect:unauthorized');

        $this->assertSame('lead', $deals['acme']->fresh()->stage);
    }

    public function test_the_payload_property_is_locked(): void
    {
        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(KanbanBoard::class, ['payload' => $this->board()->toPayload()])->set('payload', 'x');
    }
}
