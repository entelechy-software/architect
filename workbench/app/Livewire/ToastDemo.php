<?php

declare(strict_types=1);

namespace Workbench\App\Livewire;

use Entelechy\Architect\Interactive\Support\DispatchesToasts;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Buttons that raise a toast of each severity from the server. */
final class ToastDemo extends Component
{
    use DispatchesToasts;

    public function raise(string $severity): void
    {
        $this->toast(ucfirst($severity).' toast from the server', $severity);
    }

    public function render(): View
    {
        return view('workbench::livewire.toast-demo');
    }
}
