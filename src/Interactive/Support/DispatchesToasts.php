<?php

declare(strict_types=1);

namespace Entelechy\Architect\Interactive\Support;

/** Shows a toast from a Livewire component through the `architect:toast:show` event the toast container listens for. */
trait DispatchesToasts
{
    protected function toast(string $message, string $severity = 'info'): void
    {
        $this->dispatch('architect:toast:show', toast: [
            'message' => $message,
            'severity' => $severity,
            'dismissAfter' => (int) config('architect.toast.duration', 4000),
            'dismissible' => true,
        ]);
    }
}
