<?php

declare(strict_types=1);

namespace Entelechy\Architect\Insight\Livewire;

use Entelechy\Architect\Insight\Explorer\ExplorerBuilder;
use Entelechy\Architect\Insight\Explorer\ExplorerCsv;
use Entelechy\Architect\Insight\Explorer\ExplorerQuery;
use Entelechy\Architect\Insight\Explorer\ExplorerState;
use Entelechy\Architect\Interactive\Support\ClosurePayload;
use Entelechy\Architect\Support\ArchitectUser;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The live half of Architect::explorer(): the controls, the result table, paging and the download.
 *
 * Not used directly; `{{ Architect::explorer(...) }}` mounts it with the encrypted definition.
 *
 * Everything the browser can change here (the state array, the draft inputs, the URL) is untrusted. The state is rebuilt
 * from the developer's lists by ExplorerState::normalise() on every request, the permission is checked on every action
 * and every render, and a user who lacks it gets no data.
 *
 * Registration: 'architect-explorer'
 */
class ExplorerView extends Component
{
    private const SHARE_VERSION = 1;

    private const SHARE_MAX_LENGTH = 4000;

    #[Locked]
    public string $payload = '';

    /** @var array<string, mixed> */
    public array $state = [];

    /** The query, shareable as a link: a versioned, compact JSON that is validated like any other input when it is read. */
    #[Url(as: 'explore', except: '')]
    public string $share = '';

    public string $draftColumn = '';

    public string $draftOp = '';

    public string $draftValue = '';

    public string $draftValue2 = '';

    public string $draftFunction = '';

    public string $draftMeasureColumn = '';

    private ?ExplorerBuilder $resolved = null;

    public function mount(string $payload): void
    {
        $this->payload = $payload;
        $builder = $this->explorer();

        $this->state = ExplorerState::defaults($builder);

        if (! $builder->isPermitted()) {
            return;
        }

        $shared = $this->decodeShare($this->share);

        if ($shared !== null) {
            $this->state = ExplorerState::normalise($shared, $builder);
        }

        $this->share = $this->encodeShare();
    }

    // ── Actions ─────────────────────────────────────────────────────────────

    public function setMode(string $mode): void
    {
        $this->authorizeUse();
        $this->state['mode'] = $mode;
        $this->state['sort'] = null;
        $this->state['page'] = 1;
        $this->commit();
    }

    /** Sorts by a column; choosing the same one again flips the direction, and a third time returns to the default order. */
    public function sortBy(string $key): void
    {
        $this->authorizeUse();
        $current = $this->clean()['sort'];

        if ($current !== null && $current['by'] === $key) {
            $this->state['sort'] = $current['dir'] === 'asc' ? ['by' => $key, 'dir' => 'desc'] : null;
        } else {
            $this->state['sort'] = ['by' => $key, 'dir' => 'asc'];
        }

        $this->state['page'] = 1;
        $this->commit();
    }

    public function updatedState(): void
    {
        $this->authorizeUse();
        $this->state['page'] = 1;
        $this->commit();
    }

    public function updatedDraftColumn(): void
    {
        $this->draftOp = '';
        $this->draftValue = '';
        $this->draftValue2 = '';
        $this->resetErrorBag();

        $builder = $this->explorer();

        if ($this->draftColumn !== '' && isset($builder->getFilters()[$this->draftColumn])) {
            $operators = ExplorerState::operatorsFor($builder->schema()->field($this->draftColumn)->type);
            $this->draftOp = (string) array_key_first($operators);
        } else {
            $this->draftColumn = '';
        }
    }

    public function addFilter(): void
    {
        $this->authorizeUse();
        $this->resetErrorBag();
        $state = $this->clean();

        if (count($state['filters']) >= ExplorerState::MAX_FILTERS) {
            $this->addError('draft', __('architect::architect.explorer_filter_limit', ['count' => ExplorerState::MAX_FILTERS]));

            return;
        }

        [$filter, $error] = ExplorerState::checkFilter([
            'column' => $this->draftColumn,
            'op' => $this->draftOp,
            'value' => $this->draftValue,
            'value2' => $this->draftValue2,
        ], $this->explorer());

        if ($filter === null) {
            $this->addError('draft', (string) $error);

            return;
        }

        $state['filters'][] = $filter;
        $this->state = $state;
        $this->state['page'] = 1;
        $this->draftColumn = $this->draftOp = $this->draftValue = $this->draftValue2 = '';
        $this->commit();
    }

    public function removeFilter(int $index): void
    {
        $this->authorizeUse();
        $state = $this->clean();
        unset($state['filters'][$index]);
        $state['filters'] = array_values($state['filters']);
        $this->state = $state;
        $this->state['page'] = 1;
        $this->commit();
    }

    public function addMeasure(): void
    {
        $this->authorizeUse();
        $this->resetErrorBag();
        $state = $this->clean();
        $before = count($state['measures']);
        $state['measures'][] = ['fn' => $this->draftFunction, 'column' => $this->draftMeasureColumn];
        $this->state = $state;

        // normalise() drops a measure the lists do not allow, so an unchanged count means it was refused.
        if (count($this->clean()['measures']) === $before) {
            $this->addError('measure', __('architect::architect.explorer_measure_required'));

            return;
        }

        $this->state['page'] = 1;
        $this->draftFunction = $this->draftMeasureColumn = '';
        $this->commit();
    }

    public function removeMeasure(int $index): void
    {
        $this->authorizeUse();
        $state = $this->clean();
        unset($state['measures'][$index]);
        $state['measures'] = array_values($state['measures']);
        $this->state = $state;
        $this->state['sort'] = null;
        $this->state['page'] = 1;
        $this->commit();
    }

    public function resetQuery(): void
    {
        $this->authorizeUse();
        $this->state = ExplorerState::defaults($this->explorer());
        $this->draftColumn = $this->draftOp = $this->draftValue = $this->draftValue2 = $this->draftFunction = $this->draftMeasureColumn = '';
        $this->resetErrorBag();
        $this->commit();
    }

    public function goToPage(int $page): void
    {
        $this->authorizeUse();
        $this->state['page'] = max(1, $page);
        $this->commit();
    }

    public function export(): StreamedResponse
    {
        $this->authorizeUse();
        $builder = $this->explorer();

        if (! $builder->isExportable()) {
            throw new AuthorizationException(__('architect::architect.explorer_downloads_unavailable'));
        }

        return ExplorerCsv::stream($builder, $this->state, ArchitectUser::current());
    }

    // ── Rendering ───────────────────────────────────────────────────────────

    public function render(): View
    {
        $builder = $this->explorer();

        if (! $builder->isPermitted()) {
            return view('architect::insight.explorer', ['builder' => $builder, 'denied' => true, 'result' => null, 'state' => [], 'draftOperators' => [], 'summary' => false]);
        }

        $state = $this->clean();
        $result = (new ExplorerQuery($builder, $state, ArchitectUser::current()))->result();
        $this->state['page'] = $result->page;

        return view('architect::insight.explorer', [
            'builder' => $builder,
            'denied' => false,
            'result' => $result,
            'state' => $state,
            'draftOperators' => $this->draftColumn !== '' && isset($builder->getFilters()[$this->draftColumn])
                ? ExplorerState::operatorsFor($builder->schema()->field($this->draftColumn)->type)
                : [],
            'draftType' => $this->draftColumn !== '' && isset($builder->getFilters()[$this->draftColumn]) ? $builder->schema()->field($this->draftColumn)->type : null,
            'summary' => ExplorerState::summaryAvailable($builder),
            'measureColumns' => $this->measureColumns($builder),
        ]);
    }

    /** @return array<string, list<string>> aggregate function => the columns it can be applied to */
    private function measureColumns(ExplorerBuilder $builder): array
    {
        $columns = [];

        foreach (array_diff($builder->getAggregates(), ['count']) as $function) {
            $columns[$function] = array_values(array_filter(
                array_keys($builder->getColumns()),
                fn (string $key): bool => $builder->schema()->field($key)->canAggregate($function),
            ));
        }

        return $columns;
    }

    // ── Internals ───────────────────────────────────────────────────────────

    private function explorer(): ExplorerBuilder
    {
        if ($this->resolved === null) {
            $this->resolved = ExplorerBuilder::fromPayload(ClosurePayload::decode($this->payload));
            $this->resolved->validate();
        }

        return $this->resolved;
    }

    /** @throws AuthorizationException */
    private function authorizeUse(): void
    {
        if (! $this->explorer()->isPermitted()) {
            throw new AuthorizationException(__('architect::architect.explorer_permission_denied'));
        }
    }

    /** @return array{mode: string, columns: list<string>, filters: list<array{column: string, op: string, value: string|int|float|null, value2: string|int|float|null}>, sort: array{by: string, dir: string}|null, group: array{by: string, bucket: string}, measures: list<array{fn: string, column: string}>, page: int} */
    private function clean(): array
    {
        $clean = ExplorerState::normalise($this->state, $this->explorer());
        $this->state = $clean;

        return $clean;
    }

    private function commit(): void
    {
        $this->clean();
        $this->share = $this->encodeShare();
    }

    private function encodeShare(): string
    {
        $state = ExplorerState::normalise($this->state, $this->explorer());

        if ($state === ExplorerState::defaults($this->explorer())) {
            return '';
        }

        $json = json_encode(['v' => self::SHARE_VERSION, 'n' => $this->explorer()->getName(), 's' => $state], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $json === false ? '' : rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    /** @return array<array-key, mixed>|null */
    private function decodeShare(string $share): ?array
    {
        if ($share === '' || strlen($share) > self::SHARE_MAX_LENGTH || preg_match('/^[A-Za-z0-9_-]+$/', $share) !== 1) {
            return null;
        }

        $json = base64_decode(strtr($share, '-_', '+/'), true);
        $data = $json === false ? null : json_decode($json, true, 8);

        if (! is_array($data) || ($data['v'] ?? null) !== self::SHARE_VERSION || ($data['n'] ?? null) !== $this->explorer()->getName() || ! is_array($data['s'] ?? null)) {
            return null;
        }

        return $data['s'];
    }
}
