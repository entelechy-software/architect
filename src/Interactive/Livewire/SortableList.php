<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Livewire;

use Entelechy\Architect\Interactive\Sortable\SortableBuilder;
use Entelechy\Architect\Interactive\Support\DispatchesToasts;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The live half of Architect::sortable(): shows the list and saves a new order when a row is dropped.
 *
 * Not used directly; `{{ Architect::sortable(...) }}` mounts it with the encrypted definition.
 *
 * Registration: 'architect-sortable'
 */
class SortableList extends Component
{
    use DispatchesToasts;

    #[Locked]
    public string $payload = '';

    public function mount(string $payload): void
    {
        $this->payload = $payload;
    }

    /**
     * @param  list<int|string>  $ids  The ids in their new order.
     * @return bool False when nothing was saved (not allowed, or the list changed meanwhile); the browser puts the row back.
     */
    public function reorder(array $ids): bool
    {
        $sortable = $this->sortable();

        try {
            $saved = $sortable->reorder($ids);
        } catch (AuthorizationException) {
            $this->dispatch('architect:unauthorized');
            $this->toast(__('architect::architect.interactive_reorder_forbidden'), 'error');

            return false;
        }

        if (! $saved) {
            $this->toast(__('architect::architect.interactive_list_refreshed'), 'warning');

            return false;
        }

        $this->dispatch('architect:sortable:reordered', ids: $ids, model: $sortable->getModel(), name: $sortable->getName());

        return true;
    }

    public function render(): View
    {
        $sortable = $this->sortable();

        return view('architect::interactive.sortable', [
            'sortable' => $sortable,
            'records' => $sortable->records(),
            'editable' => $sortable->isEditable(),
        ]);
    }

    private function sortable(): SortableBuilder
    {
        return SortableBuilder::fromPayload($this->payload);
    }
}
