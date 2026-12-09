<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Livewire;

use Entelechy\Architect\Interactive\Kanban\KanbanBuilder;
use Entelechy\Architect\Interactive\Support\DispatchesToasts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The live half of Architect::kanban(): shows the board and saves a card dropped in another column.
 *
 * Not used directly; `{{ Architect::kanban(...) }}` mounts it with the encrypted definition.
 *
 * Registration: 'architect-kanban'
 */
class KanbanBoard extends Component
{
    use DispatchesToasts;

    #[Locked]
    public string $payload = '';

    public function mount(string $payload): void
    {
        $this->payload = $payload;
    }

    /**
     * @return bool False when the card was not moved (not allowed, refused, or no longer there); the browser puts it back.
     */
    public function move(int|string $id, string $column, int $index = 0): bool
    {
        $kanban = $this->kanban();

        try {
            $moved = $kanban->move($id, $column, $index);
        } catch (AuthorizationException) {
            $this->dispatch('architect:unauthorized');
            $this->toast(__('architect::architect.kanban_move_forbidden'), 'error');

            return false;
        } catch (ValidationException $e) {
            $this->toast((string) (collect($e->errors())->flatten()->first() ?? __('architect::architect.kanban_move_failed')), 'error');

            return false;
        }

        if (! $moved) {
            $this->toast(__('architect::architect.kanban_board_refreshed'), 'warning');

            return false;
        }

        $this->dispatch('architect:kanban:moved', id: $id, column: $column, index: $index, model: $kanban->getModel(), name: $kanban->getName());

        return true;
    }

    public function render(): View
    {
        $kanban = $this->kanban();

        return view('architect::interactive.kanban', [
            'kanban' => $kanban,
            'board' => $kanban->board(),
            'editable' => $kanban->isEditable(),
        ]);
    }

    private function kanban(): KanbanBuilder
    {
        return KanbanBuilder::fromPayload($this->payload);
    }
}
