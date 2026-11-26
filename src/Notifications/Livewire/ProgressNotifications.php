<?php

declare(strict_types=1);

namespace Entelechy\Architect\Notifications\Livewire;

use Entelechy\Architect\Notifications\Models\ArchitectProgress;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Live progress of the signed-in user's long-running jobs (see Architect::progress()).
 *
 * Place once per authenticated layout for a corner tray of every running job:
 *   <livewire:architect-progress-notifications />
 *
 * Or show specific jobs inline, as a progress bar inside a page:
 *   <livewire:architect-progress-notifications layout="inline" :keys="['export-42']" />
 *
 * It polls (architect.progress.poll_interval while something runs, idle_poll_interval otherwise, and only while the
 * tab is visible). A page that starts a job should dispatch `architect:progress:poll` so the new job shows at once. Recipient, keys and layout are locked: a browser cannot ask for someone else's progress.
 *
 * Registration: 'architect-progress-notifications'
 */
class ProgressNotifications extends Component
{
    #[Locked]
    public int $recipientId = 0;

    /** @var list<string> */
    #[Locked]
    public array $keys = [];

    #[Locked]
    public string $layout = 'tray';

    /** @param  list<string>  $keys */
    public function mount(array $keys = [], string $layout = 'tray'): void
    {
        $this->recipientId = (int) auth()->id();
        $this->keys = array_map('strval', $keys);
        $this->layout = $layout === 'inline' ? 'inline' : 'tray';
    }

    /** Hide an entry. Only the recipient's own rows can be dismissed. */
    public function dismiss(int $id): void
    {
        $this->visibleQuery()->where('id', $id)->update(['dismissed_at' => now()]);
    }

    public function dismissFinished(): void
    {
        $this->visibleQuery()->where('status', '!=', ArchitectProgress::RUNNING)->update(['dismissed_at' => now()]);
    }

    /** @return Builder<ArchitectProgress> */
    private function visibleQuery(): Builder
    {
        $query = ArchitectProgress::query()->where('recipient_id', $this->recipientId)->whereNull('dismissed_at');

        if ($this->keys !== []) {
            $query->whereIn('key', $this->keys);
        }

        return $query;
    }

    public function render(): View
    {
        if (! config('architect.progress.enabled', true) || $this->recipientId === 0) {
            return view('architect::notifications.progress', ['items' => collect(), 'active' => false, 'polling' => false]);
        }

        $query = $this->visibleQuery();

        // In the tray a finished job fades out on its own; failures and inline jobs stay until dismissed.
        if ($this->layout === 'tray') {
            $visibleFor = (int) config('architect.progress.complete_visible_seconds', 30);
            $query->where(function (Builder $q) use ($visibleFor): void {
                $q->where('status', '!=', ArchitectProgress::COMPLETED)->orWhere('finished_at', '>', now()->subSeconds($visibleFor));
            });
        }

        $items = $query->orderByDesc('updated_at')->limit((int) config('architect.progress.max_items', 5))->get();
        $active = $items->contains(fn (ArchitectProgress $p): bool => $p->isRunning() && ! $p->isStale());

        return view('architect::notifications.progress', ['items' => $items, 'active' => $active, 'polling' => true]);
    }
}
