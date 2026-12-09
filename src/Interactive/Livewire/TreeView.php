<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Livewire;

use Entelechy\Architect\Interactive\Support\DispatchesToasts;
use Entelechy\Architect\Interactive\Treeview\TreeviewBuilder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The live half of Architect::treeview(): shows the tree and runs the server callback when a node is chosen.
 *
 * Not used directly; `{{ Architect::treeview(...) }}` mounts it with the encrypted definition. Expanding, collapsing and
 * keyboard movement never reach the server.
 *
 * Registration: 'architect-treeview'
 */
class TreeView extends Component
{
    use DispatchesToasts;

    #[Locked]
    public string $payload = '';

    public function mount(string $payload): void
    {
        $this->payload = $payload;
    }

    /**
     * @return bool False when the node is not in scope (or no longer exists), or the callback refused.
     */
    public function select(int|string $id): bool
    {
        $result = null;

        try {
            $found = $this->tree()->select($id, $result);
        } catch (AuthorizationException) {
            $this->dispatch('architect:unauthorized');
            $this->toast(__('architect::architect.interactive_open_forbidden'), 'error');

            return false;
        } catch (ValidationException $e) {
            $this->toast((string) (collect($e->errors())->flatten()->first() ?? __('architect::architect.interactive_open_failed')), 'error');

            return false;
        }

        if (! $found) {
            $this->toast(__('architect::architect.interactive_item_unavailable'), 'warning');

            return false;
        }

        if ($result instanceof RedirectResponse) {
            $this->redirect($result->getTargetUrl());
        }

        return true;
    }

    public function render(): View
    {
        $tree = $this->tree();

        return view('architect::interactive.treeview', [
            'tree' => $tree,
            'nodes' => $tree->nodes(),
        ]);
    }

    private function tree(): TreeviewBuilder
    {
        return TreeviewBuilder::fromPayload($this->payload);
    }
}
