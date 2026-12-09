<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table\Livewire;

use Entelechy\Architect\Access\Approvals\ApprovalException;
use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Breadcrumbs\AutomaticBreadcrumbsResolver;
use Entelechy\Architect\Contracts\StateStore;
use Entelechy\Architect\Contracts\TenantResolver;
use Entelechy\Architect\Queues\Exports\ExportQueue;
use Entelechy\Architect\Queues\Exports\QueuedExportException;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Queues\QueueProgress;
use Entelechy\Architect\Queues\RunQueuedBulkAction;
use Entelechy\Architect\Supersearch\Contracts\HasSupersearchHook;
use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\Actions\BulkStatusAction;
use Entelechy\Architect\Table\ArchitectTableDefinition;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ArchitectBulkAction;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\Contracts\SupportsAutoRefreshFingerprint;
use Entelechy\Architect\Table\Contracts\SupportsGroupTotals;
use Entelechy\Architect\Table\Export\CsvStreamExporter;
use Entelechy\Architect\Table\Export\ExcelExporter;
use Entelechy\Architect\Table\Export\ExportRowIterator;
use Entelechy\Architect\Table\Export\HtmlExporter;
use Entelechy\Architect\Table\Filters\SelectFilter;
use Entelechy\Architect\Table\Grouping\RowGrouper;
use Entelechy\Architect\Table\Permissions\FieldVisibilityFilter;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Entelechy\Architect\Table\Permissions\RedactionFilter;
use Entelechy\Architect\Table\Permissions\RowPolicy;
use Entelechy\Architect\Table\QueryContext;
use Entelechy\Architect\Webhooks\RecordWebhooks;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * TableBuilder Livewire engine — index ("list") view.
 *
 * Mounts a ArchitectTableDefinition (passed by FQCN of the
 * ::definition() static class) and renders the searchable, sortable,
 * paginated index table the user sees first when navigating into a
 * module screen.
 *
 * Phase 5.1 commit 6 scope: list rendering, search, filter, sort,
 * paginate, archived-row toggle. Create / modify / archive actions
 * land in commits 7 (slide-over form panel) and 8 (page-mode form).
 *
 * Permission flow on every render():
 *   1. PermissionGate::assertCanRead() — Layer 2 (action gate).
 *   2. FieldVisibilityFilter::visibleColumns() — Layer 4 (column visibility).
 *   3. FieldVisibilityFilter::stripRow()      — Layer 4 (row-level keys).
 * Layer 3 (per-record canActOn) is enforced on row actions, not on read.
 */
#[Layout('layouts.app')]
class Engine extends Component
{
    /**
     * FQCN of the class whose ::definition() returns the
     * ArchitectTableDefinition this engine drives. Stored as a string so
     * Livewire can rehydrate it across requests.
     */
    public string $definitionClass = '';

    /**
     * URL-derived parent IDs (e.g. ['activity_id' => 42] when this
     * engine is mounted under /activities/{activity}/committees).
     *
     * Marked #[Reactive] so a Livewire parent component can pass a
     * dynamic scope array; when the parent updates the prop the child
     * Engine re-queries automatically without explicit events.
     *
     * @var array<string, int|string>
     */
    #[Reactive]
    public array $scope = [];

    /**
     * When true, the Engine is being rendered inside another view
     * rather than as its own full-page route. Embedded mode disables
     * URL-state synchronisation (since multiple tables on one page
     * would stomp each other's query params) and starts every prop at
     * its declared default regardless of the current URL.
     *
     * The same definition can never be embedded twice on a page —
     * Alpine duplicate-detection in the blade renders an error banner
     * if attempted.
     */
    public bool $embedded = false;

    #[TableUrl(as: 'q')]
    public string $search = '';

    /**
     * @var array<string, mixed>
     */
    #[TableUrl(as: 'f')]
    public array $filters = [];

    #[TableUrl(as: 'sort')]
    public ?string $sortColumn = null;

    #[TableUrl(as: 'dir')]
    public string $sortDirection = 'asc';

    #[TableUrl(as: 'page')]
    public int $page = 1;

    public int $perPage = 25;

    public ?int $expandedRowDetailsId = null;

    /** @var list<string> */
    #[Locked]
    public array $collapsedHierarchyRows = [];

    #[TableUrl(as: 'archived')]
    public bool $includeArchived = false;

    /**
     * Archive flow state.
     *
     * pendingArchiveId is set by confirmArchive($id) when a definition
     * declares ->requiresDeletionReason(); the view binds a modal to
     * this property and submits archive($id, $reason). For definitions
     * without the reason flag, archive($id) is dispatched directly via
     * a wire:confirm button.
     */
    public ?int $pendingArchiveId = null;

    public string $archiveReason = '';

    public ?string $archiveError = null;

    /** Phrase the user has typed into the archive confirmation input. */
    public string $archivePhraseInput = '';

    /** The exact phrase the user must type to confirm archiving (null = phrase check disabled). */
    public ?string $pendingArchiveRequiredPhrase = null;

    /**
     * Delete flow state.
     *
     * Similar to archive flow but for permanent deletion.
     * pendingDeleteId is set by confirmDelete($id) when a definition
     * declares ->deletable(reasonRequired: true).
     */
    public ?int $pendingDeleteId = null;

    public string $deleteReason = '';

    public ?string $deleteError = null;

    /** Phrase the user has typed into the delete confirmation input. */
    public string $deletePhraseInput = '';

    /** The exact phrase the user must type to confirm deletion (null = phrase check disabled). */
    public ?string $pendingDeleteRequiredPhrase = null;

    /**
     * Bulk delete flow state.
     *
     * When an action declares requiresReason() = true, clicking the button
     * opens a reason-entry modal instead of acting immediately.
     * The modal binds to bulkActionReason and submits via submitPendingBulkAction().
     */
    public ?string $pendingBulkActionKey = null;

    public string $bulkActionReason = '';

    public ?string $bulkActionError = null;

    /** Phrase the user has typed into the bulk-action phrase input. */
    public string $bulkPhraseInput = '';

    /** The exact phrase required for the pending bulk action (null = phrase check disabled). */
    public ?string $pendingBulkRequiredPhrase = null;

    /**
     * Selected row ids for bulk actions. Populated only when the
     * definition opts in via ->selectableRows(). Stored as an
     * array of int ids so JSON round-trips through Livewire are stable.
     *
     * @var array<int, int>
     */
    public array $selected = [];

    /** Bound to the page-level "select all visible" checkbox. */
    public bool $selectAllOnPage = false;

    /**
     * Cells whose redacted value the current user has explicitly revealed
     * this session, keyed by "{id}:{columnKey}" => real value. Populated
     * only via revealColumn() after an authorised, per-cell fetch — never
     * hydrated from the initial row set. Resets on full page reload.
     *
     * @var array<string, mixed>
     */
    public array $revealedCells = [];

    /** Optional success/error banner from the most recent bulk action. */
    public ?string $bulkMessage = null;

    public ?string $bulkError = null;

    /** Optional success/error banner from the most recent custom row action. */
    public ?string $rowActionMessage = null;

    public ?string $rowActionError = null;

    /**
     * Standard Engine error/loading contract — see ARCHITECT_PACKAGE_PLAN.md §0.6.
     */
    public bool $hasError = false;

    public string $errorMessage = '';

    public bool $isLoading = false;

    /** Last known auto-refresh fingerprint for this table instance. */
    public ?string $lastRefreshFingerprint = null;

    /**
     * Per-request memoisation slots for immutable lookups. Private so
     * Livewire does not attempt to serialise them between round-trips
     * (each new request rehydrates the component and these are repopulated
     * lazily on first access).
     */
    private ?ArchitectTableDefinition $cachedDefinition = null;

    private ?ArchitectDataModel $cachedDataModel = null;

    private ?Authenticatable $cachedUser = null;

    /** Sentinel so a legitimately-null user (guest) is not re-resolved every call. */
    private bool $cachedUserResolved = false;

    /**
     * @param  array<string, int|string>  $scope
     */
    public function mount(string $definitionClass, array $scope = [], bool $embedded = false): void
    {
        $this->definitionClass = $definitionClass;
        $this->scope = $scope;
        $this->embedded = $embedded;

        $def = $this->definition();

        // Embedded mode: discard any URL-bound state hydrated by Livewire
        // so embedded tables always start clean. Two tables on one page
        // would otherwise stomp each other's ?q=, ?f[]=, ?sort=, ?page=.
        if ($this->embedded) {
            $this->search = '';
            $this->filters = [];
            $this->sortColumn = null;
            $this->sortDirection = 'asc';
            $this->page = 1;
            $this->includeArchived = false;
        }

        $this->filters = array_merge($def->defaultFilters, $this->filters);

        // Seed the per-page value from the definition's default.
        // URL-hydrated value wins if present (Livewire restores it before mount).
        if ($this->perPage === 25) {
            // 25 is the Livewire default; only override it when the definition
            // specifies a different default so URL-persisted values are respected.
            $this->perPage = $def->defaultPerPage;
        }

        // Non-paginated (static) tables load all records in a single pass.
        // Only use for small datasets — no LIMIT cap is applied to the query.
        if (! $def->isPaginated) {
            $this->perPage = PHP_INT_MAX;
        }

        // Layer 2: must hold the table's read node to even land here.
        app(PermissionGate::class)->assertCanRead($this->currentUser(), $def);

        // Apply default sort if no sort specified in URL
        if ($this->sortColumn === null) {
            $this->applyDefaultSort($def);
        }

        // Notify SupersearchEngine of this table's contextual hook (if any).
        if (is_a($this->definitionClass, HasSupersearchHook::class, true)) {
            $this->dispatch('architect:supersearch:hook-mounted', [
                'componentId' => $this->getId(),
                'definitionClass' => $this->definitionClass,
            ]);
        }
    }

    /**
     * Apply default sorting from column definitions when no user sort is active.
     * Respects priority: lower numbers = higher priority (sorted first).
     */
    private function applyDefaultSort(ArchitectTableDefinition $def): void
    {
        $columnsWithDefaults = array_filter(
            $def->columns,
            fn ($col) => $col->hasDefaultSort()
        );

        if (empty($columnsWithDefaults)) {
            return;
        }

        // Sort by priority (null priority goes last)
        usort($columnsWithDefaults, function ($a, $b) {
            $aPriority = $a->getDefaultSortPriority() ?? PHP_INT_MAX;
            $bPriority = $b->getDefaultSortPriority() ?? PHP_INT_MAX;

            return $aPriority <=> $bPriority;
        });

        // Apply the highest priority (first) default sort
        // Note: Multi-column sorting would require QueryContext changes
        $primarySort = $columnsWithDefaults[0];
        $this->sortColumn = $primarySort->getKey();
        $this->sortDirection = $primarySort->getDefaultSortDirection() ?? 'asc';
    }

    public function toggleSort(string $column): void
    {
        $this->resetRowDisclosureState();
        if ($this->sortColumn === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortColumn = $column;
            $this->sortDirection = 'asc';
        }
        $this->page = 1;
    }

    public function setFilter(string $name, mixed $value): void
    {
        $this->resetRowDisclosureState();
        if ($value === null || $value === '' || $value === []) {
            unset($this->filters[$name]);
        } else {
            $this->filters[$name] = $value;
        }
        $this->page = 1;
        $this->syncBoundToolbar();
    }

    public function clearFilters(): void
    {
        $this->resetRowDisclosureState();
        $this->filters = [];
        $this->search = '';
        $this->page = 1;

        // Notify the filter offcanvas to reset its inputs imperatively.
        // The offcanvas lives inside wire:ignore + x-teleport so Alpine
        // x-effect reactivity on $wire.filters is not reliable there;
        // an explicit event is the safe alternative.
        $this->dispatch('architect:filters-cleared', instanceKey: md5($this->definitionClass));
        $this->syncBoundToolbar();
    }

    public function toggleArchived(): void
    {
        $this->resetRowDisclosureState();
        $this->includeArchived = ! $this->includeArchived;
        $this->page = 1;
    }

    public function gotoPage(int $page): void
    {
        $this->resetRowDisclosureState();
        $this->page = max(1, $page);
    }

    public function toggleRowDetails(int $rowId): void
    {
        if ($this->definition()->detailsView === null) {
            throw new \LogicException('Table row details were toggled without a detailsView() definition.');
        }
        if ($rowId < 1) {
            throw new \InvalidArgumentException('Row details require a positive record ID.');
        }

        $this->expandedRowDetailsId = $this->expandedRowDetailsId === $rowId ? null : $rowId;
    }

    public function toggleHierarchyRow(int|string $rowId): void
    {
        if ($this->definition()->hierarchyParentKey === null) {
            throw new \LogicException('Hierarchical rows were toggled without hierarchicalRows() being configured.');
        }
        $rowKey = trim((string) $rowId);
        if ($rowKey === '') {
            throw new \InvalidArgumentException('Hierarchical rows require a non-empty record ID.');
        }

        if (in_array($rowKey, $this->collapsedHierarchyRows, true)) {
            $this->collapsedHierarchyRows = array_values(array_filter(
                $this->collapsedHierarchyRows,
                static fn (string $collapsedId): bool => $collapsedId !== $rowKey,
            ));
        } elseif (count($this->collapsedHierarchyRows) < 500) {
            $this->collapsedHierarchyRows[] = $rowKey;
        }

        $this->expandedRowDetailsId = null;
    }

    private function resetRowDisclosureState(): void
    {
        $this->expandedRowDetailsId = null;
        $this->collapsedHierarchyRows = [];
    }

    /**
     * Livewire pagination compatibility shim for Filament's pagination blade.
     *
     * The TableBuilder engine stores page state in its own public $page property
     * instead of using Livewire's WithPagination trait. Filament's pagination
     * component emits the standard Livewire pagination actions, so expose the
     * same method names and map them onto the existing state model.
     */
    public function previousPage(string $pageName = 'page'): void
    {
        $this->setPage($this->page - 1, $pageName);
    }

    /**
     * Livewire pagination compatibility shim for Filament's pagination blade.
     */
    public function nextPage(string $pageName = 'page'): void
    {
        $this->setPage($this->page + 1, $pageName);
    }

    /**
     * Livewire pagination compatibility shim for Filament's pagination blade.
     */
    public function resetPage(string $pageName = 'page'): void
    {
        $this->setPage(1, $pageName);
    }

    /**
     * Livewire pagination compatibility shim for Filament's pagination blade.
     *
     * TableBuilder only supports the default page channel. Ignore alternate page
     * names so embedded third-party pagination controls cannot mutate unrelated
     * state on the component.
     */
    public function setPage(int|string $page, string $pageName = 'page'): void
    {
        if ($pageName !== 'page') {
            return;
        }

        $pageNumber = is_numeric($page) ? (int) $page : 1;

        $this->gotoPage($pageNumber);
    }

    /**
     * Change the number of records shown per page.
     *
     * The value is validated against the definition's allowlist; unknown
     * values are silently ignored so a crafted request cannot cause a
     * runaway query.  Resets to page 1 so the user always sees the start
     * of the new page size.
     */
    public function setPerPage(int $perPage): void
    {
        $def = $this->definition();

        // Allow any value when the selector is hidden (no options defined).
        if ($def->perPageOptions !== [] && ! in_array($perPage, $def->perPageOptions, true)) {
            return;
        }

        $this->perPage = $perPage;
        $this->page = 1;
        $this->resetRowDisclosureState();
    }

    public function updatedSearch(): void
    {
        $this->page = 1;
        $this->resetRowDisclosureState();
        $this->syncBoundToolbar();
    }

    public function updatedFilters(): void
    {
        $this->page = 1;
        $this->resetRowDisclosureState();
        $this->syncBoundToolbar();
    }

    /**
     * Reset to page 1 when the per-page value changes via Filament's
     * wire:model.live binding on the pagination component.
     */
    public function updatedPerPage(): void
    {
        $this->page = 1;
        $this->resetRowDisclosureState();
    }

    /**
     * Open the archive confirmation modal. Always opens a modal so the user
     * can confirm the action — even when no reason or phrase is required.
     * The phraseHint is the record name/title supplied by the blade for
     * definitions that use confirmationPhrase: null (record-specific phrase).
     */
    public function confirmArchive(int $id, string $phraseHint = ''): void
    {
        $def = $this->definition();

        if (! $def->archivable) {
            throw new \LogicException('TableBuilder engine: archive requested on a non-archivable definition');
        }

        $this->pendingArchiveId = $id;
        $this->archiveReason = '';
        $this->archiveError = null;
        $this->archivePhraseInput = '';
        $this->pendingArchiveRequiredPhrase = $def->archivablePhraseRequired
            ? ($def->archivablePhrase ?? ($phraseHint !== '' ? $phraseHint : 'this record'))
            : null;
    }

    public function cancelArchive(): void
    {
        $this->pendingArchiveId = null;
        $this->archiveReason = '';
        $this->archiveError = null;
        $this->archivePhraseInput = '';
        $this->pendingArchiveRequiredPhrase = null;
    }

    /**
     * Modal-driven archive submit. Validates phrase (if required) and
     * reason (if required) before delegating to archive().
     */
    public function submitArchive(): void
    {
        if ($this->pendingArchiveId === null) {
            return;
        }

        $def = $this->definition();

        if ($this->pendingArchiveRequiredPhrase !== null) {
            if ($this->archivePhraseInput !== $this->pendingArchiveRequiredPhrase) {
                $this->archiveError = __('architect::architect.table_confirm_phrase_required');

                return;
            }
        }

        if ($def->requiresDeletionReason && trim($this->archiveReason) === '') {
            $this->archiveError = __('architect::architect.table_archive_reason_required');

            return;
        }

        $this->archive($this->pendingArchiveId, $this->archiveReason);
    }

    /**
     * Archive (soft-delete) a single record.
     *
     * Layer 2 (remove node) and Layer 3 (canActOn) gates are enforced
     * via PermissionGate::assertCanActOnRecord. When the definition
     * declares ->requiresDeletionReason() a non-empty reason is
     * mandatory; the engine validates here so the data model can rely
     * on its presence.
     */
    public function archive(int $id, ?string $reason = null): void
    {
        $def = $this->definition();

        if (! $def->archivable) {
            throw new \LogicException('TableBuilder engine: archive requested on a non-archivable definition');
        }

        $reason = $reason !== null ? trim($reason) : null;

        if ($def->requiresDeletionReason && ($reason === null || $reason === '')) {
            $this->archiveError = __('architect::architect.table_archive_reason_required');

            return;
        }

        app(PermissionGate::class)->assertCanActOnRecord(
            $this->currentUser(),
            $def,
            $this->dataModel(),
            'remove',
            $id,
            verb: 'archive',
        );

        if ($this->heldForApproval('archive', $id, [], $reason !== '' ? $reason : null)) {
            $this->pendingArchiveId = null;
            $this->archiveReason = '';
            $this->archiveError = null;

            return;
        }

        $snapshot = $this->webhookSnapshot('archived', $id);
        $this->dataModel()->archive($id, $reason !== '' ? $reason : null);
        $this->announce('archived', $id, snapshot: $snapshot);

        $this->pendingArchiveId = null;
        $this->archiveReason = '';
        $this->archiveError = null;
    }

    /**
     * Restore a previously archived record. Permission node is the
     * same as archive (modify): if you can archive, you can restore.
     */
    public function restore(int $id): void
    {
        $def = $this->definition();

        if (! $def->archivable) {
            throw new \LogicException('TableBuilder engine: restore requested on a non-archivable definition');
        }

        app(PermissionGate::class)->assertCanActOnRecord(
            $this->currentUser(),
            $def,
            $this->dataModel(),
            'modify',
            $id,
            policyAbility: 'restore',
            verb: 'restore',
        );

        if ($this->heldForApproval('restore', $id)) {
            return;
        }

        $this->dataModel()->restore($id);
        $this->announce('restored', $id);
    }

    /**
     * Open the delete confirmation modal. Always opens a modal so the user
     * must confirm — even when no reason or phrase is required.
     * The phraseHint is the record name/title supplied by the blade for
     * definitions that use confirmationPhrase: null.
     */
    public function confirmDelete(int $id, string $phraseHint = ''): void
    {
        $def = $this->definition();

        if (! $def->deletable) {
            throw new \LogicException('TableBuilder engine: delete requested on a non-deletable definition');
        }

        $this->pendingDeleteId = $id;
        $this->deleteReason = '';
        $this->deleteError = null;
        $this->deletePhraseInput = '';
        $this->pendingDeleteRequiredPhrase = $def->deletablePhraseRequired
            ? ($def->deletablePhrase ?? ($phraseHint !== '' ? $phraseHint : 'this record'))
            : null;
    }

    public function cancelDelete(): void
    {
        $this->pendingDeleteId = null;
        $this->deleteReason = '';
        $this->deleteError = null;
        $this->deletePhraseInput = '';
        $this->pendingDeleteRequiredPhrase = null;
    }

    public function cancelPendingBulkAction(): void
    {
        $this->pendingBulkActionKey = null;
        $this->bulkActionReason = '';
        $this->bulkActionError = null;
        $this->bulkPhraseInput = '';
        $this->pendingBulkRequiredPhrase = null;
    }

    /**
     * Modal-driven bulk action submit (for actions with requiresReason() or requiresPhrase() = true).
     * Validates phrase (if required) and reason (if required), then delegates to the action's handle().
     */
    public function submitPendingBulkAction(): void
    {
        if ($this->pendingBulkActionKey === null) {
            return;
        }

        $def = $this->definition();
        $key = $this->pendingBulkActionKey;
        $action = null;

        foreach ($def->bulkActions as $candidate) {
            if ($candidate->getKey() === $key) {
                $action = $candidate;
                break;
            }
        }

        if ($action === null) {
            return;
        }

        $reason = trim($this->bulkActionReason);

        if ($this->pendingBulkRequiredPhrase !== null) {
            if ($this->bulkPhraseInput !== $this->pendingBulkRequiredPhrase) {
                $this->bulkActionError = __('architect::architect.table_confirm_phrase_required');

                return;
            }
        }

        if ($action->requiresReason() && $reason === '') {
            $this->bulkActionError = __('architect::architect.table_bulk_reason_required');

            return;
        }

        $user = $this->currentUser();
        $gate = app(PermissionGate::class);
        $gate->userCan($user, $def->permissions->remove);

        foreach ($this->selected as $id) {
            $gate->assertCanActOnRecord($user, $def, $this->dataModel(), 'remove', $id, $key === 'restore' ? 'restore' : null, in_array($key, ['archive', 'delete', 'restore'], true) ? $key : 'delete');
        }

        [$ids, $held] = $this->splitHeldForApproval($key, array_values(array_map('intval', $this->selected)), $reason);
        $result = $ids === [] ? ['success' => true, 'message' => ''] : $this->runBulk($action, $key, $ids, $reason);

        $this->bulkMessage = $result['success'] ? trim($this->approvalSummary($held).' '.$result['message']) : null;
        $this->bulkError = $result['success'] ? null : $result['message'];

        $this->selected = [];
        $this->selectAllOnPage = false;
        $this->pendingBulkActionKey = null;
        $this->bulkActionReason = '';
        $this->bulkActionError = null;
        $this->bulkPhraseInput = '';
        $this->pendingBulkRequiredPhrase = null;
    }

    /**
     * Modal-driven delete submit. Validates phrase (if required) and
     * reason (if required) before delegating to delete().
     */
    public function submitDelete(): void
    {
        if ($this->pendingDeleteId === null) {
            return;
        }

        $def = $this->definition();

        if ($this->pendingDeleteRequiredPhrase !== null) {
            if ($this->deletePhraseInput !== $this->pendingDeleteRequiredPhrase) {
                $this->deleteError = __('architect::architect.table_confirm_phrase_required');

                return;
            }
        }

        if ($def->deletableReasonRequired && trim($this->deleteReason) === '') {
            $this->deleteError = __('architect::architect.table_delete_reason_required');

            return;
        }

        $this->delete($this->pendingDeleteId, $this->deleteReason);
    }

    /**
     * Permanently delete a single record.
     *
     * Layer 2 (remove node) and Layer 3 (canActOn) gates are enforced
     * via PermissionGate::assertCanActOnRecord. When the definition
     * declares ->deletable(reasonRequired: true) a non-empty reason is
     * mandatory.
     */
    public function delete(int $id, ?string $reason = null): void
    {
        $def = $this->definition();

        if (! $def->deletable && ! $def->allowDelete) {
            throw new \LogicException('TableBuilder engine: delete requested on a non-deletable definition');
        }

        $reason = $reason !== null ? trim($reason) : null;

        if ($def->deletableReasonRequired && ($reason === null || $reason === '')) {
            $this->deleteError = __('architect::architect.table_delete_reason_required');

            return;
        }

        app(PermissionGate::class)->assertCanActOnRecord(
            $this->currentUser(),
            $def,
            $this->dataModel(),
            'remove',
            $id,
        );

        if ($this->heldForApproval('delete', $id, [], $reason !== '' ? $reason : null)) {
            $this->pendingDeleteId = null;
            $this->deleteReason = '';
            $this->deleteError = null;

            return;
        }

        $snapshot = $this->webhookSnapshot('deleted', $id);
        $this->dataModel()->delete($id, $reason !== '' ? $reason : null);
        $this->announce('deleted', $id, snapshot: $snapshot);

        $this->pendingDeleteId = null;
        $this->deleteReason = '';
        $this->deleteError = null;
    }

    /**
     * Save an inline cell edit submitted from Alpine (client-side edit state).
     *
     * Alpine tracks which cell is being edited and passes the value here
     * on commit. The server validates, permission-checks, and persists,
     * then dispatches browser events for success / error feedback.
     *
     * @param  int  $rowId  Primary key of the row being edited.
     * @param  string  $columnKey  Column key (display key, not editAs key).
     * @param  mixed  $value  New value submitted by the client.
     */
    public function saveEdit(int $rowId, string $columnKey, mixed $value): void
    {
        $def = $this->definition();

        if ($def->modifyMode !== 'inline') {
            return;
        }

        $column = $def->column($columnKey);

        if ($column === null) {
            $this->dispatch('inline-edit:error', message: __('architect::architect.inline_edit_column_not_found'));

            return;
        }

        // Column-level opt-out.
        if ($column->getModifyInline() === false) {
            $this->dispatch('inline-edit:error', message: __('architect::architect.inline_edit_column_not_editable'));

            return;
        }

        // Column-level visibility/editability permission checks for modify mode.
        if (! $this->canModifyColumnInline($column)) {
            $this->dispatch('inline-edit:error', message: __('architect::architect.inline_edit_permission_denied'));

            return;
        }

        // Validate if rules are specified.
        if ($column->getRules() !== null) {
            $validator = Validator::make(
                [$column->getEditKey() => $value],
                [$column->getEditKey() => $column->getRules()],
            );

            if ($validator->fails()) {
                $this->dispatch('inline-edit:error', message: $validator->errors()->first($column->getEditKey()));

                return;
            }
        }

        // Permission check.
        app(PermissionGate::class)->assertCanActOnRecord(
            $this->currentUser(),
            $def,
            $this->dataModel(),
            'modify',
            $rowId,
        );

        if ($this->heldForApproval('update', $rowId, [$column->getEditKey() => $value])) {
            $this->dispatch('inline-edit:error', message: $this->rowActionMessage ?? $this->rowActionError ?? __('architect::architect.held_for_approval'));

            return;
        }

        // Persist.
        $this->dataModel()->modify(
            $rowId,
            [$column->getEditKey() => $value],
        );

        $this->announce('updated', $rowId, [$column->getEditKey() => $value]);
        $this->dispatch('edit-saved');
        $this->dispatch('architect:row-saved', id: $rowId);
    }

    /**
     * Save a multi-cell row edit submitted from Alpine row-mode.
     *
     * Validates ALL fields together so cross-field rules (after:start_date,
     * same:other, etc.) fire correctly, then persists in a single modify()
     * call. Returns per-field errors keyed by editKey on validation failure.
     *
     * @param  int  $rowId  Primary key of the row being edited.
     * @param  array<string, mixed>  $values  Map of editKey => new value.
     */
    public function saveRow(int $rowId, array $values): void
    {
        $def = $this->definition();

        if ($def->modifyMode !== 'inline') {
            return;
        }

        // Build the validation rule set from the editable columns whose
        // editKey is present in the submitted values map.
        $rules = [];
        $coerced = [];
        foreach ($def->columns as $column) {
            if (! $column->isEditable() || $column->getModifyInline() === false) {
                continue;
            }
            if (! $this->canModifyColumnInline($column)) {
                continue;
            }
            $editKey = $column->getEditKey();
            if (! array_key_exists($editKey, $values)) {
                continue;
            }
            $coerced[$editKey] = $values[$editKey];
            $colRules = $column->getRules();
            if ($colRules !== null && $colRules !== '') {
                $rules[$editKey] = $colRules;
            }
        }

        if ($rules !== []) {
            $validator = Validator::make($coerced, $rules);

            if ($validator->fails()) {
                $this->dispatch(
                    'row-edit:errors',
                    rowId: $rowId,
                    errors: $validator->errors()->toArray(),
                );

                return;
            }
        }

        // Permission check.
        app(PermissionGate::class)->assertCanActOnRecord(
            $this->currentUser(),
            $def,
            $this->dataModel(),
            'modify',
            $rowId,
        );

        if ($this->heldForApproval('update', $rowId, $coerced)) {
            $this->dispatch('row-edit:errors', rowId: $rowId, errors: ['_approval' => [$this->rowActionMessage ?? $this->rowActionError ?? __('architect::architect.held_for_approval')]]);

            return;
        }

        // Persist all fields in a single call.
        $this->dataModel()->modify($rowId, $coerced);
        $this->announce('updated', $rowId, $coerced);

        $this->dispatch('edit-saved');
        $this->dispatch('architect:row-saved', id: $rowId);
    }

    private function canModifyColumnInline(Column $column): bool
    {
        $user = $this->currentUser();
        $gate = app(PermissionGate::class);

        $visibilityNode = $column->visibilityNodeForMode(false);
        if ($visibilityNode !== null && ! $gate->userCan($user, $visibilityNode)) {
            return false;
        }

        $editabilityNode = $column->editabilityNodeForMode(false);
        if ($editabilityNode !== null && ! $gate->userCan($user, $editabilityNode)) {
            return false;
        }

        return true;
    }

    /**
     * Toggle a single row id in the selection set. No-op when the
     * definition doesn't opt in to checkbox selection.
     */
    public function toggleSelect(int $id): void
    {
        if ($this->definition()->bulkActions === []) {
            return;
        }

        $idx = array_search($id, $this->selected, true);
        if ($idx === false) {
            $this->selected[] = $id;
        } else {
            unset($this->selected[$idx]);
            // Re-pack to a list so the wire payload stays a JSON array,
            // not an object. array_values() is the idiomatic one-liner.
            $this->selected = array_values($this->selected);
        }

        $this->dispatchSelectionChanged();
    }

    /**
     * Select / deselect every id passed in (typically all visible rows
     * on the current page). Idempotent.
     *
     * @param  array<int, int>  $ids
     */
    public function setSelection(array $ids, bool $select): void
    {
        if ($this->definition()->bulkActions === []) {
            return;
        }

        $current = array_flip($this->selected);
        foreach ($ids as $id) {
            if ($select) {
                $current[$id] = true;
            } else {
                unset($current[$id]);
            }
        }

        $this->selected = array_map('intval', array_keys($current));

        $this->dispatchSelectionChanged();
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->selectAllOnPage = false;
        $this->bulkMessage = null;
        $this->bulkError = null;

        $this->dispatchSelectionChanged();
    }

    /**
     * Broadcast the current selection to the page so external Alpine
     * components, sibling Livewire components, etc. can react without
     * polling the Alpine store. Always carries the instanceKey so
     * listeners can target a specific table.
     */
    private function dispatchSelectionChanged(): void
    {
        $this->dispatch(
            'architect:selection-changed',
            instanceKey: md5($this->definitionClass),
            selected: array_values($this->selected),
        );
    }

    /**
     * Invoke a bulk action by key against the current selection.
     *
     * Permission flow:
     *   - The action's permissionNode() (or a per-key default) gates
     *     the user's ability to invoke it at all.
     *   - For destructive actions (archive) the engine additionally
     *     enforces canActOn for every selected id so layer-3 scope
     *     rules are honoured per record.
     *
     * Export is special-cased: the action's handle() returns metadata
     * only; the engine dispatches a 'architect:export' browser
     * event with the selected ids so the client can navigate to the
     * streaming export endpoint (added in commit 11).
     */
    public function bulkAction(string $key): void
    {
        $def = $this->definition();
        $action = null;
        foreach ($def->bulkActions as $candidate) {
            if ($candidate->getKey() === $key) {
                $action = $candidate;
                break;
            }
        }

        if ($action === null) {
            throw new \LogicException("TableBuilder engine: unknown bulk action [{$key}]");
        }

        if ($this->selected === []) {
            $this->bulkError = __('architect::architect.table_bulk_select_rows');

            return;
        }

        $node = $action->permissionNode() ?? $this->defaultBulkPermissionNode($key);
        $user = $this->currentUser();
        $gate = app(PermissionGate::class);

        if (! $gate->userCan($user, $node)) {
            throw new AuthorizationException(
                "TableBuilder bulk action [{$key}] requires permission [{$node}]."
            );
        }

        // For destructive actions, enforce per-record scope before proceeding.
        if (in_array($key, ['archive', 'delete', 'restore'], true)) {
            foreach ($this->selected as $id) {
                $gate->assertCanActOnRecord($user, $def, $this->dataModel(), 'remove', $id, $key === 'restore' ? 'restore' : null, $key);
            }
        } else {
            $gate->assertGoverned($user, $def, $key);
        }

        if ($key === 'export') {
            $this->dispatch('architect:export', ids: $this->selected, definitionClass: $this->definitionClass);
            $this->bulkMessage = __('architect::architect.table_export_started', ['count' => count($this->selected)]);

            return;
        }

        if ($key === 'copy') {
            $this->dispatch('architect:copy', ids: $this->selected, definitionClass: $this->definitionClass);

            return;
        }

        if ($key === 'email') {
            $this->dispatch('architect:bulk-email', ids: $this->selected, definitionClass: $this->definitionClass);

            return;
        }

        if ($key === 'status') {
            /** @var BulkStatusAction $action */
            $this->dispatch('architect:bulk-status', ids: $this->selected, options: $action->options(), definitionClass: $this->definitionClass);

            return;
        }

        // For actions that require a reason or phrase, open the generic modal.
        if ($action->requiresReason() || $action->requiresPhrase()) {
            $this->pendingBulkActionKey = $key;
            $this->bulkActionReason = '';
            $this->bulkActionError = null;
            $this->bulkPhraseInput = '';
            $this->pendingBulkRequiredPhrase = $action->requiresPhrase() ? ($action->getPhrase() ?? 'confirm') : null;

            return;
        }

        [$ids, $held] = $this->splitHeldForApproval($key, array_values(array_map('intval', $this->selected)));

        if ($ids === []) {
            $this->bulkMessage = $this->approvalSummary($held);
            $this->selected = [];
            $this->selectAllOnPage = false;

            return;
        }

        $result = $this->runBulk($action, $key, $ids);

        $this->bulkMessage = $result['success'] ? trim($this->approvalSummary($held).' '.$result['message']) : null;
        $this->bulkError = $result['success'] ? null : $result['message'];

        $this->selected = [];
        $this->selectAllOnPage = false;
    }

    /**
     * Default permission node when a bulk action declines to declare
     * its own. archive → remove; export → read; everything else
     * inherits modify (the broad CRUD gate).
     */
    private function defaultBulkPermissionNode(string $key): string
    {
        return app(PermissionGate::class)->bulkNode($this->definition(), $key);
    }

    /**
     * Export the dataset to the specified format (CSV, Excel, PDF, or HTML).
     *
     * Respects the read permission. When ids is provided, exports only
     * those specific rows (driven by bulk selection).
     *
     * @param  string  $format  One of: 'csv', 'excel', 'pdf', 'html'
     * @param  array<int, int>|null  $ids
     */
    public function export(string $format = 'csv', ?array $ids = null): StreamedResponse|Response|View|null
    {
        $def = $this->definition();

        if (count($def->exportFormats) === 0) {
            throw new \LogicException('TableBuilder engine: export requested on a non-exportable definition');
        }

        if (! in_array($format, $def->exportFormats, true)) {
            throw new \InvalidArgumentException("Export format '{$format}' not enabled (allowed: ".implode(', ', $def->exportFormats).')');
        }

        $user = $this->currentUser();
        app(PermissionGate::class)->assertCanRead($user, $def);
        app(PermissionGate::class)->assertGoverned($user, $def, 'export');

        if ($def->exportQueue !== null && $format !== 'print') {
            $rows = $ids !== null && $ids !== [] ? count($ids) : $this->dataModel()->forList($this->buildQueryContext(page: 1, perPage: 1))->total();
            $queue = app(ExportQueue::class);

            if ($queue->shouldQueue($def, $format, $rows)) {
                try {
                    $queue->queue($this->definitionClass, $def, $format, $this->buildQueryContext(page: 1, perPage: CsvStreamExporter::PAGE_SIZE), $ids, $user);
                } catch (QueuedExportException $e) {
                    $this->bulkMessage = null;
                    $this->bulkError = $e->getMessage();

                    return null;
                }

                $this->bulkError = null;
                $this->bulkMessage = __('architect::architect.table_export_preparing', ['count' => $rows]);

                return null;
            }
        }

        $context = $this->buildQueryContext(page: 1, perPage: CsvStreamExporter::PAGE_SIZE);

        return match ($format) {
            'csv' => app(CsvStreamExporter::class)->stream($def, $context, $ids, $user),
            'excel' => app(ExcelExporter::class)->stream($def, $context, $ids, $user),
            'html' => app(HtmlExporter::class)->stream($def, $context, $ids, $user),
            'print' => $this->print(),
            // TODO: implement a real PdfExporter (e.g. using Browsershot or
            // DomPDF). For now, fall back to the HTML exporter so users can
            // use the browser's built-in Print → Save as PDF.
            'pdf' => app(HtmlExporter::class)->stream($def, $context, $ids, $user),
            default => throw new \LogicException("Export format '{$format}' not yet implemented"),
        };
    }

    /**
     * Reveal the real value of a redacted, revealable cell for a single
     * record. Called by wire:click from the reveal icon rendered next to
     * a masked cell. Fetches only that one row from the data model —
     * the real value is never present in the initial page payload.
     *
     * Authorisation is two-layered, matching toggleColumn()/handleRowAction():
     *   1. Column::revealable() permission node (RedactionFilter::canReveal).
     *   2. Table-level read scope for this specific record (Layer 3).
     */
    public function revealColumn(string $columnKey, int $id): void
    {
        $def = $this->definition();
        $column = $def->column($columnKey);

        if ($column === null) {
            throw new \LogicException("Unknown column '{$columnKey}'");
        }

        $user = $this->currentUser();

        if (! app(RedactionFilter::class)->canReveal($user, $column)) {
            abort(403, 'Insufficient permissions to reveal this value');
        }

        app(PermissionGate::class)->assertCanActOnRecord($user, $def, $this->dataModel(), 'read', $id);

        $row = $this->dataModel()->forList(new QueryContext(
            search: '',
            filters: ['id' => $id],
            sortColumn: null,
            sortDirection: 'asc',
            page: 1,
            perPage: 1,
            includeArchived: true,
            scope: $this->scope,
        ))->items()[0] ?? null;

        if ($row === null) {
            abort(404, 'Record not found');
        }

        $row = $this->ensureArray($row);

        $this->revealedCells["{$id}:{$columnKey}"] = $row[$columnKey] ?? '';
    }

    /** Whether the cell at (row $id, $columnKey) has already been revealed this session. */
    public function isRevealed(int $id, string $columnKey): bool
    {
        return array_key_exists("{$id}:{$columnKey}", $this->revealedCells);
    }

    /**
     * Restore any cells the user has already revealed this session,
     * overriding the freshly-redacted value computed for this render.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function applyRevealedOverrides(array $row): array
    {
        if ($this->revealedCells === [] || ! isset($row['id'])) {
            return $row;
        }

        $id = (int) $row['id'];
        foreach ($row as $key => $value) {
            if (array_key_exists("{$id}:{$key}", $this->revealedCells)) {
                $row[$key] = $this->revealedCells["{$id}:{$key}"];
            }
        }

        return $row;
    }

    /**
     * Flip the boolean value of a toggleable column for a single record.
     *
     * Called by wire:click from the toggle switch cell. Reads the current
     * value from the row and inverts it, then delegates to modify().
     * Permission defaults to the table's modify node unless the column
     * declares its own ->toggleable(permission: '...').
     */
    public function toggleColumn(string $columnKey, int $id): void
    {
        $def = $this->definition();

        $column = $def->column($columnKey);

        if ($column === null || ! $column->isToggleable()) {
            throw new \LogicException("Column '{$columnKey}' is not toggleable");
        }

        $permissionNode = $column->getTogglePermission() ?? $def->permissions->modify;

        if (! app(PermissionGate::class)->userCan($this->currentUser(), $permissionNode)) {
            abort(403, 'Insufficient permissions to toggle this column');
        }

        app(PermissionGate::class)->assertCanActOnRecord(
            $this->currentUser(),
            $def,
            $this->dataModel(),
            'modify',
            $id,
        );

        // Single atomic UPDATE that flips the value in-place. Replaces the
        // previous read + exists + update sequence (3 round-trips → 1).
        // Note: forList() cannot be used here because the QueryContext does not
        // carry filterDefinitions, so filters: ['id' => $id] would be silently
        // ignored by ModuleTableFilterPipeline and the wrong row would be read.
        $modelClass = $this->dataModel()->modelClass();

        /** @var Builder<Model> $query */
        $query = $modelClass::whereKey($id);
        $affected = $query->update([
            $columnKey => DB::raw(
                'CASE WHEN '.$query->getQuery()->getGrammar()->wrap($columnKey).' = 1 THEN 0 ELSE 1 END'
            ),
        ]);

        if ($affected === 0) {
            abort(404, 'Record not found');
        }
    }

    /**
     * Handle a custom row action (e.g., 'clone', 'email', 'view-audit').
     *
     * Validates permission and visibility checks from the RowAction
     * definition, then dispatches a browser event for client-side / redirect handling.
     */
    public function handleRowAction(string $key, int $id): void
    {
        $def = $this->definition();
        $action = collect($def->rowActions)->first(fn ($a) => $a->getKey() === $key);

        if ($action === null) {
            throw new \LogicException("Unknown row action '{$key}'");
        }

        $user = $this->currentUser();

        // Permission check via PermissionGate — consistent with blade-side rendering.
        $permission = $action->getPermission();
        if ($permission !== null) {
            if (! app(PermissionGate::class)->userCan($user, $permission)) {
                abort(403, 'Insufficient permissions for this action');
            }
        }

        // A row action that names a policy ability: the table's policy must allow it for this record.
        if ($action->getAbility() !== null) {
            app(PermissionGate::class)->assertAbilityOnRecord($user, $def, $this->dataModel(), $action->getAbility(), $id);
        }

        app(PermissionGate::class)->assertGoverned($user, $def, $action->getKey(), $this->dataModel(), $id);

        // Visibility check: fetch the actual row to confirm it exists.
        $row = $this->dataModel()->forList(new QueryContext(
            search: '',
            filters: ['id' => $id],
            sortColumn: null,
            sortDirection: 'asc',
            page: 1,
            perPage: 1,
            includeArchived: true,
            scope: $this->scope,
        ))->items()[0] ?? null;

        if ($row === null || ! $action->isVisibleFor($this->ensureArray($row))) {
            abort(404, 'Record not found or action not available');
        }

        // If the action declares a custom panel view, open the panel in
        // 'custom' mode rather than dispatching a generic browser event.
        if ($action->getPanelBlade() !== null) {
            $this->dispatch('architect:open-custom',
                definitionClass: $this->definitionClass,
                title: $action->getPanelTitle() ?? $action->getLabel(),
                blade: $action->getPanelBlade(),
                data: $this->ensureArray($row),
            );

            return;
        }

        // 'view' action: open the panel in view mode. FormPanel::openView()
        // uses Model::viewAll() when the model implements HasViewAll, and
        // otherwise falls back to a generic label/value list built from the
        // table's column definitions — so ->viewable() works out of the box
        // without requiring a hand-written viewAll() method.
        if ($action->getKey() === 'view') {
            $this->dispatch('architect:open-view',
                definitionClass: $this->definitionClass,
                id: $id,
            );

            return;
        }

        // 'clone' action (auto-added by ->clonable()): duplicate the record
        // immediately when the bound data model supports it, rather than
        // dispatching a browser event that nothing listens for by default.
        if ($action->getKey() === 'clone') {
            if ($def->approval?->covers('create') === true) {
                $this->rowActionMessage = null;
                $this->rowActionError = __('architect::architect.table_clone_approval_blocked');

                return;
            }

            $dataModel = $this->dataModel();
            if ($dataModel instanceof AbstractEloquentDataModel) {
                $copyId = $dataModel->duplicate($id, $def->clonableExcept);
                $this->announce('created', $copyId);
                $this->rowActionMessage = __('architect::architect.table_clone_success');
                $this->rowActionError = null;

                return;
            }
        }

        // Default: dispatch browser event for client-side / redirect handling.
        $this->dispatch('row-action:'.$key, id: $id);
    }

    /**
     * Invoke a one-off custom row action registered via
     * TableBuilder::customRowAction(). Unlike handleRowAction(), this
     * always runs the action's handle() against the row and surfaces the
     * result as an inline success/error banner — there is no panel/URL/
     * browser-event branching because ArchitectRowAction is purely a
     * server-logic contract.
     */
    public function handleCustomRowAction(string $key, int $id): void
    {
        $def = $this->definition();
        $action = collect($def->customRowActions)->first(fn ($a) => $a->getKey() === $key);

        if ($action === null) {
            throw new \LogicException("Unknown custom row action '{$key}'");
        }

        $user = $this->currentUser();
        $node = $action->permissionNode() ?? $this->definition()->permissions->modify;

        if (! app(PermissionGate::class)->userCan($user, $node)) {
            abort(403, 'Insufficient permissions for this action');
        }

        app(PermissionGate::class)->assertGoverned($user, $this->definition(), $action->getKey(), $this->dataModel(), $id);

        // Visibility check: fetch the actual row to confirm it exists.
        $row = $this->dataModel()->forList(new QueryContext(
            search: '',
            filters: ['id' => $id],
            sortColumn: null,
            sortDirection: 'asc',
            page: 1,
            perPage: 1,
            includeArchived: true,
            scope: $this->scope,
        ))->items()[0] ?? null;

        if ($row === null || ! $action->isVisibleFor($this->ensureArray($row))) {
            abort(404, 'Record not found or action not available');
        }

        $result = $action->handle($id, $this->dataModel());

        $this->rowActionMessage = $result['success'] ? $result['message'] : null;
        $this->rowActionError = $result['success'] ? null : $result['message'];
    }

    /**
     * Generate a print-friendly view of the current table.
     */
    public function print(): View
    {
        $def = $this->definition();
        $user = $this->currentUser();

        app(PermissionGate::class)->assertCanRead($user, $def);

        $visibility = app(FieldVisibilityFilter::class);
        $columns = $visibility->visibleColumns($user, $def);
        $allowedFlip = $visibility->allowedKeysForRow($columns);

        // Print view caps at 1000 rows — beyond that the rendered HTML
        // would exhaust browser memory anyway. Heavier exports should
        // use the CSV/Excel paths which truly stream.
        $printCap = 1000;

        $context = $this->buildQueryContext(
            page: 1,
            perPage: ExportRowIterator::PAGE_SIZE,
        );

        // Use the same iterator the exporters use — honours
        // SupportsExportStreaming when the data model implements it,
        // otherwise pages forList() in PAGE_SIZE chunks. Materialise
        // into a plain array so the Blade template can foreach + count.
        $rows = [];
        foreach (ExportRowIterator::iterate(
            $this->dataModel(),
            $context,
            $printCap,
        ) as $row) {
            $rows[] = $visibility->stripRowUsingAllowed($this->ensureArray($row), $allowedFlip);
        }

        return view('architect::table.print', [
            'definition' => $def,
            'columns' => $columns,
            'rows' => $rows,
            'truncated' => count($rows) >= $printCap,
            'rowCap' => $printCap,
        ]);
    }

    /**
     * Re-render trigger fired by sibling FormPanel after a successful
     * create / modify. The handler body is intentionally empty —
     * Livewire re-renders the component on any public action call.
     *
     * The optional $instanceKey payload lets the emitter target a
     * specific Engine instance when several embedded tables share the
     * page. An empty key is treated as a legacy broadcast and refreshes
     * every listening Engine (preserves backwards compatibility for any
     * caller that hasn't been updated yet).
     */
    #[On('architect:refresh')]
    public function refresh(string $instanceKey = ''): void
    {
        if ($instanceKey !== '' && $instanceKey !== md5($this->definitionClass)) {
            $this->skipRender();
        }
    }

    /**
     * Auto-refresh pre-check. If a fingerprint is configured and unchanged,
     * skip render to avoid full table rebuild; otherwise allow normal render.
     */
    public function checkAutoRefreshFingerprint(string $instanceKey = ''): void
    {
        if ($instanceKey !== '' && $instanceKey !== md5($this->definitionClass)) {
            $this->skipRender();

            return;
        }

        $def = $this->definition();
        $fingerprintOn = $def->autoRefreshFingerprintOn;

        if ($fingerprintOn === null || $fingerprintOn === '') {
            return;
        }

        $fingerprint = $this->computeAutoRefreshFingerprint($fingerprintOn);

        // Unsupported fingerprint strategy for this model/context: fall
        // back to normal render behavior (no skip optimization).
        if ($fingerprint === null) {
            return;
        }

        if ($this->lastRefreshFingerprint !== null && hash_equals($this->lastRefreshFingerprint, $fingerprint)) {
            $this->skipRender();

            return;
        }

        $this->lastRefreshFingerprint = $fingerprint;
    }

    /**
     * External fire-and-forget filter setter — lets any component on the
     * page (Alpine button, sibling Livewire component, plain JS) drive
     * a specific Engine instance's filter state without holding a wire
     * reference. Guarded by instanceKey so multiple embedded tables on
     * the same page each only respond to their own targeted events.
     */
    #[On('architect:set-filter')]
    public function externalSetFilter(string $instanceKey, string $name, mixed $value): void
    {
        if ($instanceKey !== md5($this->definitionClass)) {
            $this->skipRender();

            return;
        }

        $this->setFilter($name, $value);
    }

    #[On('architect:toolbar:request-state')]
    public function requestToolbarState(string $toolbarKey, string $boundTarget): void
    {
        $binding = $this->definition()->toolbarBinding;
        if ($binding === null || $toolbarKey !== $binding['toolbar'] || ! $this->matchesToolbarTarget($boundTarget)) {
            $this->skipRender();

            return;
        }
        $this->syncBoundToolbar();
    }

    public function announceToolbarState(): void
    {
        $this->syncBoundToolbar();
    }

    /** @param array<string, mixed> $payload */
    #[On('architect:toolbar:bound-changed')]
    public function receiveToolbarState(array $payload): void
    {
        $definition = $this->definition();
        $binding = $definition->toolbarBinding;
        if ($binding === null || ($payload['toolbarKey'] ?? null) !== $binding['toolbar']
            || ! is_string($payload['boundTarget'] ?? null) || ! $this->matchesToolbarTarget($payload['boundTarget'])) {
            $this->skipRender();

            return;
        }
        app(PermissionGate::class)->assertCanRead($this->currentUser(), $definition);
        $state = $payload['state'] ?? null;
        if (! is_array($state)) {
            throw new \InvalidArgumentException('Invalid bound toolbar state.');
        }
        $changes = [];
        foreach ($binding['mapping'] as $source => $target) {
            [$type, $key] = explode('.', $source, 2);
            $bucket = $type === 'search' ? 'searchValues' : 'radioValues';
            $values = $state[$bucket] ?? null;
            if (! is_array($values) || ! array_key_exists($key, $values) || ! is_string($values[$key])) {
                throw new \InvalidArgumentException("Invalid bound toolbar value for '{$source}'.");
            }
            $value = $values[$key];
            if (strlen($value) > 4096) {
                throw new \InvalidArgumentException("Bound toolbar value for '{$source}' is too long.");
            }
            if ($type === 'radio' && $value !== '') {
                $filter = $definition->filtersByName()[substr($target, 7)] ?? null;
                if (! $filter instanceof SelectFilter
                    || ! in_array($value, array_map('strval', array_keys($filter->getOptions())), true)) {
                    throw new \InvalidArgumentException("Invalid bound toolbar option for '{$target}'.");
                }
            }
            $changes[$target] = $value;
        }
        foreach ($changes as $target => $value) {
            if ($target === 'search') {
                $this->search = $value;
            } elseif ($value === '') {
                unset($this->filters[substr($target, 7)]);
            } else {
                $this->filters[substr($target, 7)] = $value;
            }
        }
        $this->page = 1;
        $this->resetRowDisclosureState();
        $this->syncBoundToolbar();
    }

    private function matchesToolbarTarget(string $target): bool
    {
        return $target === $this->definitionClass || $target === md5($this->definitionClass);
    }

    private function syncBoundToolbar(): void
    {
        $definition = $this->definition();
        $binding = $definition->toolbarBinding;
        if ($binding === null) {
            return;
        }
        app(PermissionGate::class)->assertCanRead($this->currentUser(), $definition);
        $state = [];
        foreach ($binding['mapping'] as $source => $target) {
            $value = $target === 'search' ? $this->search : ($this->filters[substr($target, 7)] ?? '');
            if (! is_string($value) && ! is_int($value)) {
                throw new \UnexpectedValueException("Table value for '{$target}' cannot be represented by a toolbar control.");
            }
            $state[$source] = (string) $value;
        }
        $this->dispatch('architect:toolbar:receive-state', toolbarKey: $binding['toolbar'], state: $state);
    }

    public function render(): View
    {
        $def = $this->definition();
        $user = $this->currentUser();

        $this->isLoading = true;
        $this->hasError = false;
        $this->errorMessage = '';

        $hierarchyParents = [];

        try {
            // Re-assert read on every render — defence in depth in case
            // session permissions changed between mount and re-render.
            app(PermissionGate::class)->assertCanRead($user, $def);

            $visibility = app(FieldVisibilityFilter::class);
            $columns = $visibility->visibleColumns($user, $def);
            // Compute the allow-key map once and reuse for every row in the
            // page; previously stripRow() recomputed visibleColumns() twice
            // per row, which dominated render time on large pages.
            $allowedFlip = $visibility->allowedKeysForRow($columns);

            $context = $this->buildQueryContext();

            $paginator = $this->dataModel()->forList($context);
            $policyAbilities = [];

            $redaction = app(RedactionFilter::class);
            $rows = array_map(
                function (mixed $row) use ($def, $user, $columns, $visibility, $allowedFlip, $redaction, &$hierarchyParents): array {
                    $rawRow = $this->ensureArray($row);
                    if ($def->hierarchyParentKey !== null && isset($rawRow['id'])) {
                        $hierarchyParents[(string) $rawRow['id']] = $rawRow[$def->hierarchyParentKey] ?? null;
                    }

                    return $this->applyRevealedOverrides(
                        $redaction->redactRow($user, $columns, $visibility->stripRowUsingAllowed($rawRow, $allowedFlip))
                    );
                },
                $paginator->items()
            );

            // A table gated by a Laravel policy: leave out rows the user may not view, and note per row what they may do.
            $rowPolicy = RowPolicy::for($def, $this->dataModel()->modelClass());

            if ($rowPolicy !== null) {
                [$rows, $policyAbilities] = $rowPolicy->apply($user, array_values($rows));
            }

            // When viewing the archived set of an archivable table, every row returned
            // by the query is by definition archived. Inject the flag so the blade does
            // not rely on each data model opting-in to setting 'archived' in toListRow().
            if ($def->archivable && $this->includeArchived) {
                $rows = array_map(
                    fn (array $row): array => array_merge(['archived' => true], $row),
                    $rows,
                );
            }
        } catch (AuthorizationException $e) {
            $this->hasError = true;
            $this->errorMessage = __('architect::architect.table_permission_denied_view');
            $this->dispatch('architect:unauthorized');
            $columns = [];
            $rows = [];
            $policyAbilities = [];
            $paginator = new LengthAwarePaginator([], 0, $this->perPage, $this->page);
        } catch (\Throwable $e) {
            $this->hasError = true;
            $this->errorMessage = __('architect::architect.table_load_error');
            report($e);
            $columns = [];
            $rows = [];
            $policyAbilities = [];
            $paginator = new LengthAwarePaginator([], 0, $this->perPage, $this->page);
        } finally {
            $this->isLoading = false;
        }

        $hierarchyRows = [];
        if ($def->hierarchyParentKey !== null && ! $this->hasError) {
            [$rows, $hierarchyRows] = $this->buildHierarchicalRows(array_values($rows), $hierarchyParents);
        }

        // Share definition with layout so pageTitle and breadcrumbs are available.
        // Skip when embedded (e.g. inside SPA tabs) so we don't overwrite the
        // parent component's SpaSharedDefinition which owns breadcrumb inheritance.
        if (! $this->embedded) {
            if ($def->breadcrumbMode === 'automatic') {
                $def->breadcrumbs = app(AutomaticBreadcrumbsResolver::class)->forTable($def, request());
            }

            view()->share('definition', $def);
        }

        [$rows, $groupHeaders] = $this->groupRows($def, $columns, array_values($rows));
        $columnHeaderGroups = $this->columnHeaderGroups($columns);
        $hasGroupedHeaders = count(array_filter(
            $columnHeaderGroups,
            static fn (array $group): bool => $group['label'] !== null,
        )) > 0;

        return view('architect::table.engine', [
            'definition' => $def,
            'columns' => $columns,
            'columnHeaderGroups' => $columnHeaderGroups,
            'hasGroupedHeaders' => $hasGroupedHeaders,
            'hierarchyRows' => $hierarchyRows,
            'rows' => $rows,
            'groupHeaders' => $groupHeaders,
            'policyAbilities' => $policyAbilities,
            'policyCanCreate' => $def->policy === null || app(PermissionGate::class)->policyAllows($user, $def, 'create'),
            'nodeCan' => $this->buttonAccess($user, $def),
            'governanceNotices' => $this->governanceNotices($user, $def),
            'approvalPending' => $def->approval !== null ? app(ApprovalService::class)->pendingForRecords($this->definitionClass, array_values(array_filter(array_map(fn ($row): int => (int) ($row['id'] ?? 0), $rows)))) : [],
            'paginator' => $paginator,
            // Stable per-instance identifier used for offcanvas IDs,
            // localStorage keys, the Alpine state-mirror store, and
            // event payload guarding (set-filter, refresh, etc.).
            'instanceKey' => md5($this->definitionClass),
            // Pre-computed total so the blade's Alpine state mirror
            // can publish it without re-reading the paginator.
            'total' => $paginator->total(),
            'embedded' => $this->embedded,
        ]);
    }

    /**
     * @param  list<Column>  $columns
     * @return list<array{label: string|null, columns: list<Column>}>
     */
    private function columnHeaderGroups(array $columns): array
    {
        $groups = [];

        foreach ($columns as $column) {
            $label = $column->getHeaderGroup();
            $lastIndex = count($groups) - 1;
            if ($label !== null && isset($groups[$lastIndex]) && $groups[$lastIndex]['label'] === $label) {
                $groups[$lastIndex]['columns'][] = $column;

                continue;
            }

            $groups[] = ['label' => $label, 'columns' => [$column]];
        }

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, mixed>  $parentIds
     * @return array{0: list<array<string, mixed>>, 1: array<string, array{depth: int, hasChildren: bool}>}
     */
    private function buildHierarchicalRows(array $rows, array $parentIds): array
    {
        $indexesById = [];
        $idsByIndex = [];

        foreach ($rows as $index => $row) {
            if (! isset($row['id']) || ! is_scalar($row['id']) || (string) $row['id'] === '') {
                throw new \LogicException('TableBuilder: hierarchicalRows() requires every current-page row to have a scalar, non-empty id.');
            }

            $id = (string) $row['id'];
            $lookupKey = 'row:'.$id;
            if (isset($indexesById[$lookupKey])) {
                throw new \LogicException('TableBuilder: hierarchicalRows() requires unique row ids on the current page.');
            }

            $indexesById[$lookupKey] = $index;
            $idsByIndex[$index] = $id;
        }

        $children = [];
        $roots = [];
        foreach ($rows as $index => $row) {
            $id = $idsByIndex[$index];
            $parentId = $parentIds[$id] ?? null;
            $parentLookupKey = is_scalar($parentId) && (string) $parentId !== '' ? 'row:'.$parentId : null;

            if ($parentLookupKey !== null && $parentLookupKey !== 'row:'.$id && isset($indexesById[$parentLookupKey])) {
                $children[$parentLookupKey][] = $index;
            } else {
                $roots[] = $index;
            }
        }

        $collapsedIds = array_fill_keys($this->collapsedHierarchyRows, true);
        $orderedRows = [];
        $hierarchyRows = [];
        $visited = [];

        $visit = function (int $index, int $depth, bool $hiddenByAncestor = false) use (&$visit, &$orderedRows, &$hierarchyRows, &$visited, $rows, $idsByIndex, $children, $collapsedIds): void {
            $id = $idsByIndex[$index];
            $lookupKey = 'row:'.$id;
            if (isset($visited[$lookupKey])) {
                return;
            }

            $visited[$lookupKey] = true;
            $rowChildren = $children[$lookupKey] ?? [];
            if (! $hiddenByAncestor) {
                $hierarchyRows[$id] = ['depth' => $depth, 'hasChildren' => $rowChildren !== []];
                $orderedRows[] = $rows[$index];
            }

            foreach ($rowChildren as $childIndex) {
                $visit($childIndex, $depth + 1, $hiddenByAncestor || isset($collapsedIds[$id]));
            }
        };

        foreach ($roots as $index) {
            $visit($index, 0);
        }

        foreach (array_keys($rows) as $index) {
            $visit($index, 0);
        }

        return [$orderedRows, $hierarchyRows];
    }

    /**
     * Puts each group's rows together and works out the group headers (keyed by the index of a group's first row).
     *
     * @param  list<Column>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return array{0: list<array<string, mixed>>, 1: array<int, array{key: string, label: string, count: int, total: int|null, summary: string|null}>}
     */
    private function groupRows(ArchitectTableDefinition $def, array $columns, array $rows): array
    {
        $grouping = $def->grouping;

        if ($grouping === null || $rows === [] || $this->hasError) {
            return [$rows, []];
        }

        $optionLabels = [];
        $totals = null;

        if (is_string($grouping->by)) {
            foreach ($columns as $column) {
                if ($column->getKey() === $grouping->by) {
                    foreach ($column->getOptions() ?? [] as $value => $label) {
                        $optionLabels[(string) $value] = is_array($label) ? (string) ($label['label'] ?? $value) : (string) $label;
                    }
                }
            }

            $orderColumn = $grouping->orderColumn();
            $dataModel = $this->dataModel();

            if ($orderColumn !== null && $dataModel instanceof SupportsGroupTotals) {
                try {
                    $totals = $dataModel->groupTotals($this->buildQueryContext(), $orderColumn);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        $grouped = RowGrouper::group($rows, $grouping, $optionLabels, $totals === [] ? null : $totals);

        return [$grouped['rows'], $grouped['headers']];
    }

    public function definition(): ArchitectTableDefinition
    {
        if ($this->cachedDefinition !== null) {
            return $this->cachedDefinition;
        }

        $class = $this->definitionClass;

        if (! class_exists($class) || ! is_subclass_of($class, ProvidesTableDefinition::class)) {
            throw new \LogicException(
                "TableBuilder engine: '{$class}' must implement ".ProvidesTableDefinition::class
            );
        }

        /** @var ArchitectTableDefinition $def */
        $def = $class::definition();

        return $this->cachedDefinition = $def;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>|null  $snapshot
     */
    private function announce(string $type, int $id, array $changes = [], ?array $snapshot = null): void
    {
        app(RecordWebhooks::class)->record($this->definition(), $this->definitionClass, $this->dataModel(), $type, $id, $this->currentUser(), $changes, $snapshot);
    }

    /** @return array<string, mixed>|null */
    private function webhookSnapshot(string $type, int $id): ?array
    {
        return app(RecordWebhooks::class)->snapshot($this->definition(), $this->definitionClass, $this->dataModel(), $type, $id);
    }

    /**
     * Runs a bulk action now, or hands it to the queue when the table asks for that and enough records are chosen.
     *
     * @param  list<int>  $ids
     * @return array{success: bool, message: string, count?: int}
     */
    private function runBulk(ArchitectBulkAction $action, string $key, array $ids, ?string $reason = null): array
    {
        $def = $this->definition();

        if ($def->bulkQueue === null || ! $def->bulkQueue->covers($key, count($ids))) {
            $type = RecordWebhooks::eventForBulk($key);
            $snapshots = [];

            if ($type !== null && $type !== 'restored') {
                foreach ($ids as $id) {
                    $snapshots[$id] = $this->webhookSnapshot($type, $id);
                }
            }

            $result = $action->handle($ids, $this->dataModel(), $reason);

            if ($type !== null && $result['success']) {
                foreach ($ids as $id) {
                    $this->announce($type, $id, snapshot: $snapshots[$id] ?? null);
                }
            }

            return $result;
        }

        $user = $this->currentUser();

        if ($user === null) {
            return ['success' => false, 'message' => __('architect::architect.table_bulk_sign_in_required')];
        }

        $manager = app(QueueManager::class);
        $progressKey = 'bulk-'.Str::uuid();
        $job = new RunQueuedBulkAction($this->definitionClass, $key, $ids, $reason !== null && $reason !== '' ? $reason : null, $manager->capture($user)->toArray(), $progressKey, $def->bulkQueue->chunk);
        $manager->route($job, $def->bulkQueue->connection, $def->bulkQueue->queue);
        // Reported before the dispatch: on the sync queue the job has finished when dispatch returns.
        QueueProgress::report($progressKey, $user, fn ($p) => $p->label($action->getLabel().': '.($def->title ?? 'records'))->indeterminate());
        dispatch($job);

        return ['success' => true, 'message' => count($ids).' records are being processed in the background. You will see how it is going in your notifications.'];
    }

    /**
     * Holds a change for approval when the table asks for it. True when the change was held, or refused, and so must not be
     * applied now; the person is told which in the banner above the table.
     *
     * @param  'update'|'delete'|'archive'|'restore'  $action
     * @param  array<string, mixed>  $changes
     */
    private function heldForApproval(string $action, int $id, array $changes = [], ?string $reason = null): bool
    {
        $def = $this->definition();

        if ($def->approval === null) {
            return false;
        }

        try {
            $request = app(ApprovalService::class)->hold($this->definitionClass, $def, $this->dataModel(), $this->currentUser(), $action, $id, $changes, $reason);
        } catch (ApprovalException $e) {
            $this->rowActionMessage = null;
            $this->rowActionError = $e->getMessage();

            return true;
        }

        if ($request === null) {
            return false;
        }

        $this->rowActionError = null;
        $this->rowActionMessage = __('architect::architect.table_approval_sent');
        $this->dispatch('architect:approvals-changed', instanceKey: md5($this->definitionClass));

        return true;
    }

    /**
     * For a bulk archive, delete or restore: puts the records that need approval forward as requests and returns the rest.
     *
     * @param  list<int>  $ids
     * @return array{0: list<int>, 1: array{held: int, refused: int}} the ids to apply now, and how many were held or refused
     */
    private function splitHeldForApproval(string $key, array $ids, ?string $reason = null): array
    {
        $def = $this->definition();
        $summary = ['held' => 0, 'refused' => 0];

        if ($def->approval === null || ! in_array($key, ['archive', 'delete', 'restore'], true)) {
            return [$ids, $summary];
        }

        $service = app(ApprovalService::class);
        $apply = [];

        foreach ($ids as $id) {
            try {
                $request = $service->hold($this->definitionClass, $def, $this->dataModel(), $this->currentUser(), $key, (int) $id, [], $reason !== null && $reason !== '' ? $reason : null);
            } catch (ApprovalException) {
                $summary['refused']++;

                continue;
            }

            if ($request === null) {
                $apply[] = (int) $id;
            } else {
                $summary['held']++;
            }
        }

        if ($summary['held'] > 0) {
            $this->dispatch('architect:approvals-changed', instanceKey: md5($this->definitionClass));
        }

        return [$apply, $summary];
    }

    /** @param  array{held: int, refused: int}  $held */
    private function approvalSummary(array $held): string
    {
        $parts = [];

        if ($held['held'] > 0) {
            $parts[] = $held['held'].' sent for approval.';
        }

        if ($held['refused'] > 0) {
            $parts[] = $held['refused'].' skipped: already waiting for approval.';
        }

        return implode(' ', $parts);
    }

    /**
     * Which of the table's buttons the user gets: the permission node for the kind of action, and no governance policy
     * refusing that verb.
     *
     * @return array<string, bool>
     */
    private function buttonAccess(?Authenticatable $user, ArchitectTableDefinition $def): array
    {
        $gate = app(PermissionGate::class);
        $node = fn (string $node, string $verb): bool => $gate->userCan($user, $node) && $gate->governanceAllows($user, $def, $verb);

        return [
            'create' => $node($def->permissions->create, 'create'),
            'modify' => $node($def->permissions->modify, 'update'),
            'remove' => $node($def->permissions->remove, 'delete'),
            'archive' => $node($def->permissions->remove, 'archive'),
            'restore' => $node($def->permissions->remove, 'restore'),
        ];
    }

    /**
     * Why a kind of action is unavailable because of a governance policy, for the notice above the table. Only verbs
     * the table actually offers are listed.
     *
     * @return array<string, string> verb => reason
     */
    private function governanceNotices(?Authenticatable $user, ArchitectTableDefinition $def): array
    {
        $registry = app(GovernanceRegistry::class);

        if ($registry->isEmpty()) {
            return [];
        }

        $offered = array_filter([
            'create' => $def->creatable,
            'update' => $def->modifiable,
            'delete' => $def->deletable || $def->allowDelete,
            'archive' => $def->archivable,
            'export' => $def->exportFormats !== [],
        ]);
        $notices = [];

        foreach (array_keys($offered) as $verb) {
            $decision = $registry->decideFor($user, $def, $verb, probe: true);

            if (! $decision->allowed) {
                $notices[$verb] = (string) $decision->message;
            }
        }

        return $notices;
    }

    private function dataModel(): ArchitectDataModel
    {
        if ($this->cachedDataModel !== null) {
            return $this->cachedDataModel;
        }

        /** @var ArchitectDataModel $instance */
        $instance = app($this->definition()->dataModelClass);

        return $this->cachedDataModel = $instance;
    }

    private function currentUser(): ?Authenticatable
    {
        if ($this->cachedUserResolved) {
            return $this->cachedUser;
        }

        $this->cachedUser = ArchitectUser::current();
        $this->cachedUserResolved = true;

        return $this->cachedUser;
    }

    /**
     * Loads a previously persisted UI-state payload (remembered filters,
     * bookmarked filters, hidden columns) for the current user/tenant.
     *
     * A no-op — returning null — when `architect.state.mode` is not
     * `database` (localStorage mode is fully client-owned) or when there
     * is no authenticated user.
     *
     * @return array<string, mixed>|null
     */
    public function loadTableState(string $name): ?array
    {
        if (config('architect.state.mode') !== 'database') {
            return null;
        }

        $user = $this->currentUser();
        if (! $user) {
            return null;
        }

        return app(StateStore::class)->get(
            (int) $user->getAuthIdentifier(),
            app(TenantResolver::class)->resolve()->identifier,
            'table',
            $this->stateKey($name)
        );
    }

    /**
     * Persists a UI-state payload for the current user/tenant. A no-op
     * when `architect.state.mode` is not `database` or there is no
     * authenticated user.
     */
    public function saveTableState(string $name, mixed $value): void
    {
        if (config('architect.state.mode') !== 'database') {
            return;
        }

        $user = $this->currentUser();
        if (! $user) {
            return;
        }

        app(StateStore::class)->put(
            (int) $user->getAuthIdentifier(),
            app(TenantResolver::class)->resolve()->identifier,
            'table',
            $this->stateKey($name),
            ['value' => $value]
        );
    }

    /**
     * Deletes a persisted UI-state payload for the current user/tenant.
     * A no-op when `architect.state.mode` is not `database` or there is
     * no authenticated user.
     */
    public function forgetTableState(string $name): void
    {
        if (config('architect.state.mode') !== 'database') {
            return;
        }

        $user = $this->currentUser();
        if (! $user) {
            return;
        }

        app(StateStore::class)->forget(
            (int) $user->getAuthIdentifier(),
            app(TenantResolver::class)->resolve()->identifier,
            'table',
            $this->stateKey($name)
        );
    }

    /**
     * Namespaces a UI-state name to this table definition so multiple
     * tables sharing the same state table/scope never collide.
     */
    private function stateKey(string $name): string
    {
        return md5($this->definitionClass).':'.$name;
    }

    /**
     * Paginators built from query-builder reads return stdClass items;
     * paginators built from collection mappings (as in
     * CommitteesTableModel) return arrays. Normalise here so the
     * visibility filter sees a uniform array shape.
     *
     * @return array<string, mixed>
     */
    private function ensureArray(mixed $row): array
    {
        if (is_array($row)) {
            /** @var array<string, mixed> $row */
            return $row;
        }

        if (is_object($row)) {
            /** @var array<string, mixed> $vars */
            $vars = get_object_vars($row);

            return $vars;
        }

        throw new \RuntimeException(
            'TableBuilder engine: paginator row must be array or object, got '.get_debug_type($row)
        );
    }

    /**
     * Build the QueryContext used by render(), export() and print().
     *
     * All three call sites previously inlined an identical 9-arg
     * QueryContext constructor; centralising the assembly removes the
     * repetition and guarantees future fields (e.g. an additional
     * scope channel) are added in one place. Defaults reflect the
     * common "current page" view; override $page/$perPage for
     * full-result-set callers (export, print).
     *
     * NOTE: handleRowAction() is deliberately NOT routed through this
     * helper — it issues a degenerate id-lookup query with empty
     * search/filters, perPage=1 and includeArchived=true, sharing none
     * of the user-facing context.
     */
    private function buildQueryContext(?int $page = null, ?int $perPage = null): QueryContext
    {
        $def = $this->definition();

        return new QueryContext(
            search: $this->search,
            filters: $this->filters,
            sortColumn: $this->sortColumn,
            sortDirection: $this->sortDirection === 'desc' ? 'desc' : 'asc',
            page: $page ?? $this->page,
            perPage: $perPage ?? $this->perPage,
            includeArchived: $this->includeArchived,
            scope: $this->scope,
            filterDefinitions: $def->filtersByName(),
            searchableColumns: $this->searchableColumnKeys($def),
            groupColumn: $this->groupOrderColumn($def),
        );
    }

    /** The column to order by for grouping, but only if the user is allowed to see it (ordering would leak its values' order). */
    private function groupOrderColumn(ArchitectTableDefinition $def): ?string
    {
        $column = $def->grouping?->orderColumn();

        if ($column === null) {
            return null;
        }

        $visible = app(FieldVisibilityFilter::class)->visibleColumns($this->currentUser(), $def);

        foreach ($visible as $candidate) {
            if ($candidate->getKey() === $column) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function searchableColumnKeys(ArchitectTableDefinition $def): array
    {
        return array_values(array_map(
            fn (Column $column): string => $column->getKey(),
            array_filter($def->columns, fn (Column $column): bool => $column->isSearchable())
        ));
    }

    /**
     * Resolve an auto-refresh fingerprint via model-provided strategy.
     *
     * Returns null when unsupported, which signals the caller to fall back
     * to normal full refresh behavior.
     */
    private function computeAutoRefreshFingerprint(string $fingerprintOn): ?string
    {
        $model = $this->dataModel();
        if (! $model instanceof SupportsAutoRefreshFingerprint) {
            return null;
        }

        $raw = $model->refreshFingerprint($this->buildQueryContext(), $fingerprintOn);
        if ($raw === null) {
            return null;
        }

        return (string) $raw;
    }
}
