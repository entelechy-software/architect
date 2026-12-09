<?php

declare(strict_types=1);

namespace Entelechy\Architect\Table;

use Closure;
use Entelechy\Architect\Access\Approvals\ApprovalContext;
use Entelechy\Architect\Access\Approvals\TableApproval;
use Entelechy\Architect\Access\Policies\TablePolicy;
use Entelechy\Architect\Breadcrumbs\BreadcrumbTrail;
use Entelechy\Architect\Forms\ArchitectFormDefinition;
use Entelechy\Architect\Forms\ArchitectWizardDefinition;
use Entelechy\Architect\Navigator\ArchitectNavigatorDefinition;
use Entelechy\Architect\Queues\Exports\TableExportQueue;
use Entelechy\Architect\Queues\TableBulkQueue;
use Entelechy\Architect\Queues\TableImportQueue;
use Entelechy\Architect\Support\LiveRefresh;
use Entelechy\Architect\Table\Actions\BulkArchiveAction;
use Entelechy\Architect\Table\Actions\BulkCopyAction;
use Entelechy\Architect\Table\Actions\BulkDeleteAction;
use Entelechy\Architect\Table\Actions\BulkEmailAction;
use Entelechy\Architect\Table\Actions\BulkExportAction;
use Entelechy\Architect\Table\Actions\BulkRestoreAction;
use Entelechy\Architect\Table\Actions\BulkStatusAction;
use Entelechy\Architect\Table\Actions\HeaderAction;
use Entelechy\Architect\Table\Actions\RowAction;
use Entelechy\Architect\Table\Contracts\ArchitectBulkAction;
use Entelechy\Architect\Table\Contracts\ArchitectDataModel;
use Entelechy\Architect\Table\Contracts\ArchitectField;
use Entelechy\Architect\Table\Contracts\ArchitectFilter;
use Entelechy\Architect\Table\Contracts\ArchitectRowAction;
use Entelechy\Architect\Table\Filters\SelectFilter;
use Entelechy\Architect\Table\Grouping\TableGrouping;
use Entelechy\Architect\Table\Import\ImportDefinition;
use Entelechy\Architect\Webhooks\TableWebhook;
use Entelechy\Architect\Webhooks\WebhookEndpoint;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Fluent builder for ArchitectTableDefinition.
 *
 * Usage:
 *   TableBuilder::make()
 *       ->title('Activity Committees')
 *       ->model(CommitteesTableModel::class)
 *       ->permissions(read: '...', create: '...', modify: '...', remove: '...')
 *       ->column(...)
 *       ->field(...)
 *       ->build()
 *
 * The builder is mutable and chainable. Calling build() produces the
 * immutable definition. Definitions returned by ::definition() in module
 * classes can either return the builder directly (the engine will call
 * build() implicitly) or call ->build() themselves — both shapes are
 * supported via the toDefinition() helper on the engine.
 */
final class TableBuilder
{
    private ?string $title = null;

    private ?string $pageTitle = null;

    /** @var array<int, array{title: string, url?: string|false, menu?: array<int, array{title: string, url?: string|false}>}> */
    private array $breadcrumbs = [];

    /** @var 'manual'|'automatic' */
    private string $breadcrumbMode = 'manual';

    private bool $breadcrumbAutoIncludeHome = true;

    private string $breadcrumbAutoHomeTitle;

    private string $breadcrumbAutoHomeUrl = '/';

    private bool $breadcrumbAutoIncludeCurrent = true;

    /** @var class-string<ArchitectDataModel>|null */
    private ?string $dataModelClass = null;

    private ?PermissionMap $permissions = null;

    private ?TablePolicy $policy = null;

    private ?string $resource = null;

    private ?TableApproval $approval = null;

    private ?TableExportQueue $exportQueue = null;

    private ?TableBulkQueue $bulkQueue = null;

    private ?TableImportQueue $importQueue = null;

    /** @var list<TableWebhook> */
    private array $webhooks = [];

    /** @var list<string> */
    private array $webhookSecrets = [];

    /** Whether the New button / create flow is enabled. Defaults to on. */
    private bool $creatable = true;

    /** Whether the Edit button / modify flow is enabled. Defaults to on. */
    private bool $modifiable = true;

    /** Dispatch architect:open-record instead of the default create panel. */
    private bool $createOpenInTab = false;

    private ?string $createTabType = null;

    /** Fallback URL when no ModuleTabsManager is present. */
    private ?string $createUrl = null;

    /** Dispatch architect:open-record instead of the default edit panel. */
    private bool $modifyOpenInTab = false;

    private ?string $modifyTabType = null;

    /** Fallback URL when no ModuleTabsManager is present. */
    private ?string $modifyUrl = null;

    private string $formMode = 'slide-over';

    private bool $filterPersistence = false;

    private bool $filterBookmarkFilters = false;

    /** @var list<Column> */
    private array $columns = [];

    /** @var list<ArchitectField> */
    private array $fields = [];

    /** @var list<ArchitectFilter> */
    private array $filters = [];

    /** @var array<string, mixed> */
    private array $defaultFilters = [];

    /** @var array{toolbar: string, mapping: array<string, string>}|null */
    private ?array $toolbarBinding = null;

    private bool $archivable = false;

    private bool $requiresDeletionReason = false;

    private bool $allowUnarchive = true;

    private bool $allowDelete = false;

    private bool $deletable = false;

    private bool $deletableReasonRequired = false;

    private bool $deletablePhraseRequired = false;

    private ?string $deletablePhrase = null;

    private bool $archivablePhraseRequired = false;

    private ?string $archivablePhrase = null;

    private bool $animateRows = true;

    private bool $animatePanels = true;

    private bool $animateErrors = true;

    private bool $animateButtons = true;

    private bool $selectableRows = false;

    private ?string $createMode = null;

    /** @var list<string>|null Column names editable in create mode (null = all) */
    private ?array $createColumns = null;

    private ?string $modifyMode = null;

    /** @var list<string>|null Column names editable in modify mode (null = all) */
    private ?array $modifyColumns = null;

    private ?CustomForm $customCreateForm = null;

    private ?CustomForm $customModifyForm = null;

    /** @var list<ArchitectBulkAction> */
    private array $bulkActions = [];

    /** @var list<string> */
    private array $exportFormats = [];

    /** @var list<RowAction> */
    private array $rowActions = [];

    /** @var list<ArchitectRowAction> */
    private array $customRowActions = [];

    /** @var list<HeaderAction> */
    private array $headerActions = [];

    private bool $clonable = false;

    /** @var list<string> */
    private array $clonableExcept = [];

    private bool $auditable = false;

    private ?string $documentationUrl = null;

    private bool $viewable = false;

    private ?string $viewUrl = null;

    private bool $hideId = false;

    private ?ArchitectNavigatorDefinition $navigator = null;

    private ?ImportDefinition $importDefinition = null;

    /**
     * Custom page-level alert banners rendered above the table.
     *
     * @var list<array{type: string, message: string}>
     */
    private array $alerts = [];

    /** When true, the engine's auto-detected default banners (e.g. read-only) are suppressed. */
    private bool $suppressAutoAlerts = false;

    private bool $hideSearchBar = false;

    /** Auto-refresh interval in seconds; null disables polling. */
    private ?int $autoRefreshSeconds = null;

    /** When auto-refresh is enabled, render a live countdown badge next to the refresh button. */
    private bool $autoRefreshCountdown = false;

    /** Optional column/key used for auto-refresh fingerprint checks. */
    private ?string $autoRefreshFingerprintOn = null;

    /** Right-click / long-press on a row opens its row actions as a menu. */
    private bool $rowContextMenu = false;

    private ?LiveRefresh $liveRefresh = null;

    private ?TableGrouping $grouping = null;

    /** When true, the create form stays open and clears its fields after a successful save. */
    private bool $persistOnCreate = false;

    /**
     * Records-per-page selector shown in the card-footer.
     *
     * $defaultPerPage is the initial perPage value loaded by the engine.
     * $perPageOptions is the ordered list of values shown in the selector;
     * the default value must be a member of this list.
     *
     * Set to an empty array to hide the selector and use a fixed page size.
     *
     * @var list<int>
     */
    private array $perPageOptions = [25, 50, 100];

    private int $defaultPerPage = 25;

    /** Scroll mode; null = derived automatically from whether paginate() was called. */
    private ?string $scrollMode = null;

    /** For container scroll: number of visible body rows before overflow. */
    private ?int $visibleRows = null;

    /** Whether paginate() was explicitly configured. */
    private bool $isPaginated = false;

    private bool $virtualizeRows = false;

    private int $virtualizedRowHeight = 48;

    private int $virtualizedOverscan = 8;

    private int $virtualizedMaxRows = 40;

    /** @var array{title: ?string, description: ?string}|null */
    private ?array $emptyState = null;

    /** @var list<string> */
    private array $columnOrder = [];

    private ?string $detailsView = null;

    private ?string $hierarchyParentKey = null;

    private function __construct()
    {
        $this->breadcrumbAutoHomeTitle = __('architect::architect.breadcrumb_home');
    }

    public static function make(): self
    {
        return new self;
    }

    public function title(?string $title): self
    {
        $clone = clone $this;
        $clone->title = $title;

        return $clone;
    }

    public function pageTitle(?string $pageTitle): self
    {
        $clone = clone $this;
        $clone->pageTitle = $pageTitle;

        return $clone;
    }

    /**
     * Set breadcrumb navigation items.
     *
     * Matches singleTable pattern. Each breadcrumb is an array
     * with 'title' (string), optional 'url' (string|false), and optional
     * 'menu' items for future dropdown rendering.
     *
     * Example:
     *   ->breadcrumbs([
     *       ['title' => 'Activities', 'url' => '/activities'],
     *       ['title' => 'Committees'],
     *   ])
     *
     * @param  array<int, array{title: string, url?: string|false|null, menu?: array<int, array{title: string, url?: string|false|null}>}>  $breadcrumbs
     */
    public function breadcrumbs(array $breadcrumbs): self
    {
        $clone = clone $this;
        $clone->breadcrumbs = BreadcrumbTrail::fromArray($breadcrumbs)->toArray();
        $clone->breadcrumbMode = 'manual';

        return $clone;
    }

    /**
     * Set breadcrumb mode to either manual or automatic resolution.
     *
     * @param  'manual'|'automatic'  $mode
     */
    public function breadcrumbsMode(string $mode): self
    {
        $clone = clone $this;
        $clone->breadcrumbMode = $mode;

        return $clone;
    }

    /**
     * Enable automatic breadcrumb generation from request path + table title.
     */
    public function breadcrumbsAutomatic(
        bool $enabled = true,
        bool $includeHome = true,
        ?string $homeTitle = null,
        string $homeUrl = '/',
        bool $includeCurrent = true,
    ): self {
        $homeTitle ??= __('architect::architect.breadcrumb_home');

        if (trim($homeTitle) === '') {
            throw new \InvalidArgumentException('breadcrumbsAutomatic homeTitle must be a non-empty string.');
        }

        if ($includeHome && trim($homeUrl) === '') {
            throw new \InvalidArgumentException('breadcrumbsAutomatic homeUrl must be a non-empty string when includeHome is true.');
        }

        $clone = clone $this;
        $clone->breadcrumbMode = $enabled ? 'automatic' : 'manual';
        $clone->breadcrumbAutoIncludeHome = $includeHome;
        $clone->breadcrumbAutoHomeTitle = $homeTitle;
        $clone->breadcrumbAutoHomeUrl = $homeUrl;
        $clone->breadcrumbAutoIncludeCurrent = $includeCurrent;

        return $clone;
    }

    /**
     * @param  class-string<ArchitectDataModel>  $class
     */
    public function model(string $class): self
    {
        $clone = clone $this;
        $clone->dataModelClass = $class;

        return $clone;
    }

    /**
     * Defers to a Laravel policy (`viewAny`, `create`, `view`, `update`, `delete`, `restore`), per record, alongside the
     * permission nodes if you also call permissions(), or on its own. Pass the policy class, or nothing to use the policy
     * Laravel resolves for the model. See the Policies docs for which method guards what.
     *
     * @param  class-string|null  $policy
     */
    public function policy(?string $policy = null): self
    {
        if ($policy !== null && ! class_exists($policy)) {
            throw new \InvalidArgumentException("TableBuilder::policy(): class '{$policy}' does not exist.");
        }

        $clone = clone $this;
        $clone->policy = new TablePolicy($policy);

        return $clone;
    }

    /**
     * The name this table's actions go by in governance policies: `invoices` makes them `invoices.view`, `invoices.delete`
     * and so on. Without it the model's table name is used.
     */
    public function resource(string $resource): self
    {
        if (preg_match('/^[A-Za-z0-9_:-]{1,80}$/D', $resource) !== 1) {
            throw new \InvalidArgumentException("TableBuilder::resource(): '{$resource}' is not a valid name (letters, digits and _ : -; no dots).");
        }

        $clone = clone $this;
        $clone->resource = $resource;

        return $clone;
    }

    /**
     * Holds changes for approval: instead of applying, a matching create, update or delete is recorded as a request that
     * someone holding `$approverPermission` approves (and it is then applied) or rejects. Nothing changes until then.
     *
     * @param  Closure(Model, ApprovalContext): bool|bool  $when  decides, per change, whether it needs approval; the model holds the proposed values. true holds every change of the kinds named.
     * @param  string  $approverPermission  permission node an approver must hold (answered by the permission resolver, so roles, the Gate and Spatie all work)
     * @param  list<string>  $actions  any of create, update, delete (archive is a delete; restore is an update)
     * @param  bool  $allowSelfApproval  whether the person who asked may approve their own request
     * @param  bool  $rejectionNeedsReason  whether a rejection must say why
     */
    public function requiresApproval(
        Closure|bool $when = true,
        string $approverPermission = '',
        array $actions = TableApproval::KINDS,
        bool $allowSelfApproval = false,
        bool $rejectionNeedsReason = true,
    ): self {
        if ($approverPermission === '') {
            throw new \InvalidArgumentException('TableBuilder::requiresApproval(): approverPermission is required.');
        }

        $unknown = array_diff($actions, TableApproval::KINDS);

        if ($unknown !== [] || $actions === []) {
            throw new \InvalidArgumentException("TableBuilder::requiresApproval(): actions must be some of create, update, delete; got '".implode("', '", $unknown ?: ['(none)'])."'.");
        }

        $clone = clone $this;
        $clone->approval = new TableApproval($when, $approverPermission, array_values(array_unique($actions)), $allowSelfApproval, $rejectionNeedsReason);

        return $clone;
    }

    /**
     * Generates an export on the queue, instead of streaming it, when it has more than `$rows` rows. The person is told in the
     * app (a progress notification with a download link) and, optionally, by Laravel notification (mail) when the file is
     * ready. Smaller exports still stream straight to the browser.
     *
     * Needs the architect_queued_exports table (run the package migrations) and a queue worker. Queued exports are
     * for signed-in users: the job acts as them, so what they may export is decided again when it runs.
     *
     * @param  int  $rows  exports of more rows than this are queued (default: the streamed export's own cap)
     * @param  string|null  $connection  queue connection (default: architect.queues.connection, then the application's)
     * @param  string|null  $queue  queue name
     * @param  list<string>  $notify  notification channels for "your export is ready" (the user model must be Notifiable); empty for in-app only
     */
    public function queueWhenOverRows(int $rows = 5000, ?string $connection = null, ?string $queue = null, array $notify = ['mail']): self
    {
        if ($rows < 1) {
            throw new \InvalidArgumentException('TableBuilder::queueWhenOverRows(): rows must be at least 1.');
        }

        $clone = clone $this;
        $clone->exportQueue = new TableExportQueue($rows, $connection, $queue, $notify);

        return $clone;
    }

    /**
     * Runs bulk actions on the queue, instead of in the request, when more than `$records` records are selected. The person
     * is told how it is going in the app (a progress notification) and when it is done.
     *
     * The job acts as the person who asked, and decides again what they may do to each record when it runs (records they may
     * no longer act on are skipped, and the message says how many). Records held for approval are put forward as requests when
     * the action is chosen, not by the job. Export is not queued here; see queueWhenOverRows().
     *
     * @param  int  $records  actions on more records than this are queued
     * @param  list<string>|null  $only  the bulk action keys to queue (default: all but export)
     * @param  int  $chunk  records handled, and progress reported, at a time
     */
    public function queueBulkActions(int $records = 25, ?array $only = null, ?string $connection = null, ?string $queue = null, int $chunk = 100): self
    {
        if ($records < 1 || $chunk < 1) {
            throw new \InvalidArgumentException('TableBuilder::queueBulkActions(): records and chunk must be at least 1.');
        }

        $clone = clone $this;
        $clone->bulkQueue = new TableBulkQueue($records, $only, $connection, $queue, $chunk);

        return $clone;
    }

    /**
     * Commits an import on the queue, instead of in the request, when it has more than `$rows` rows. The person is told how it
     * is going in the app (a progress notification); the batch appears in the import history as it starts.
     *
     * @param  int  $rows  imports of more rows than this are queued
     */
    public function queueImportsOver(int $rows = 500, ?string $connection = null, ?string $queue = null): self
    {
        if ($rows < 1) {
            throw new \InvalidArgumentException('TableBuilder::queueImportsOver(): rows must be at least 1.');
        }

        $clone = clone $this;
        $clone->importQueue = new TableImportQueue($rows, $connection, $queue);

        return $clone;
    }

    /**
     * Sends a signed webhook to `$url` when records of this table change. Call it more than once for more receivers.
     *
     * The request is a JSON POST sent from the queue (so a slow or failing receiver never holds up the save), signed with the
     * secret (see webhookSecret()), and retried with backoff on 5xx, 408, 429 and connection errors. Every delivery is logged.
     *
     * @param  list<string>  $events  created, updated, deleted, archived, restored, imported, approval_requested, approval_approved, approval_rejected, approval_cancelled, or * for all
     * @param  string|list<string>|null  $secret  signs the payload; several secrets sign with each while one is rotated out. Default: webhookSecret()
     * @param  array<string, string>  $headers  extra headers (an API key, a tenant): kept in code, never stored
     * @param  list<string>|null  $only  columns to include in the payload's record (default: every column the table declares that is not redacted or permission-restricted)
     * @param  list<string>|null  $except  columns to leave out
     */
    public function webhook(string $url, array $events = ['created', 'updated', 'deleted', 'archived', 'restored'], string|array|null $secret = null, array $headers = [], ?array $only = null, ?array $except = null, ?string $name = null): self
    {
        if (trim($url) === '') {
            throw new \InvalidArgumentException('TableBuilder::webhook(): url is required.');
        }

        if ($events === [] || array_filter($events, fn ($event): bool => preg_match('/^[A-Za-z0-9_*-]{1,60}$/D', $event) !== 1) !== []) {
            throw new \InvalidArgumentException('TableBuilder::webhook(): events must be a list of event names such as created, updated, deleted.');
        }

        $problems = [];
        $headers = WebhookEndpoint::headers($headers, $name ?? 'webhook', $problems);

        $clone = clone $this;
        $clone->webhooks[] = new TableWebhook(trim($url), $events, $secret === null ? [] : (array) $secret, $headers, $only, $except, $name);

        return $clone;
    }

    /** The secret table webhooks are signed with when they are not given their own. Read it from the environment, never write it in code. */
    public function webhookSecret(string ...$secrets): self
    {
        $clone = clone $this;
        $clone->webhookSecrets = array_values(array_filter($secrets, fn (string $secret): bool => $secret !== ''));

        return $clone;
    }

    public function permissions(string $read, string $create, string $modify, string $remove): self
    {
        $clone = clone $this;
        $clone->permissions = new PermissionMap($read, $create, $modify, $remove);

        return $clone;
    }

    /**
     * Disable (or re-enable) both the create and modify flows in one call.
     *
     * Shortcut for ->creatable(!$readOnly)->modifiable(!$readOnly). Archiving
     * and deletion are unaffected — control those independently via
     * ->archivable() / ->deletable().
     */
    public function readOnly(bool $readOnly = true): self
    {
        $clone = clone $this;
        $clone->creatable = ! $readOnly;
        $clone->modifiable = ! $readOnly;

        return $clone;
    }

    /**
     * Enable or disable the New button / create flow. Enabled by default.
     */
    public function creatable(bool $creatable = true): self
    {
        $clone = clone $this;
        $clone->creatable = $creatable;

        return $clone;
    }

    /**
     * Enable or disable the Edit button / modify flow. Enabled by default.
     */
    public function modifiable(bool $modifiable = true): self
    {
        $clone = clone $this;
        $clone->modifiable = $modifiable;

        return $clone;
    }

    /**
     * Configure the form-rendering mode for create and modify actions.
     *
     * Valid create modes: 'slide-over' | 'modal' | 'wizard'
     * Valid modify modes: 'slide-over' | 'modal' | 'wizard' | 'inline'
     *
     * 'inline' modify uses the new smart inline-edit engine — clicking a
     * cell with dependencies opens the whole row; clicking a cell with
     * no dependencies (or marked ->modifyInline()) opens just that cell.
     *
     * Both legacy single-string and named-arg invocations are accepted:
     *   ->formMode('slide-over')                              (legacy)
     *   ->formMode(create: 'slide-over', modify: 'inline')   (consolidated)
     */
    public function formMode(
        string $create = 'slide-over',
        string $modify = 'slide-over',
    ): self {
        $clone = clone $this;
        $panelModes = ['slide-over', 'modal', 'wizard'];

        if (! in_array($create, $panelModes, true)) {
            throw new \InvalidArgumentException(
                'create form mode must be one of: '.implode(', ', $panelModes).". Got '{$create}'"
            );
        }

        $modifyValid = array_merge($panelModes, ['inline']);
        if (! in_array($modify, $modifyValid, true)) {
            throw new \InvalidArgumentException(
                'modify form mode must be one of: '.implode(', ', $modifyValid).". Got '{$modify}'"
            );
        }

        // Panel-render style — fall back to create's style when modify is inline.
        $clone->formMode = $modify === 'inline' ? $create : $modify;

        // Auto-enable create + modify (legacy ->create()/->modify() flags).
        $clone->createMode = 'slide-out';
        $clone->modifyMode = $modify === 'inline' ? 'inline' : 'slide-out';

        return $clone;
    }

    /**
     * Attach a custom Forms Core definition to either create or modify flow.
     *
     * @param  class-string  $definitionClass
     */
    public function customForm(
        string $for,
        string $definitionClass,
        string $mode = 'modal',
        ?string $url = null,
        ?string $tabType = null,
        ?string $callbackQueryKey = 'architect_refresh',
        bool $postMessageRefresh = true,
    ): self {
        if (! in_array($for, ['create', 'modify'], true)) {
            throw new \InvalidArgumentException("customForm for must be 'create' or 'modify', got '{$for}'");
        }

        $clone = clone $this;
        $config = new CustomForm(
            definitionClass: $definitionClass,
            mode: $mode,
            url: $url,
            tabType: $tabType,
            callbackQueryKey: $callbackQueryKey,
            postMessageRefresh: $postMessageRefresh,
        );

        if ($for === 'create') {
            $clone->customCreateForm = $config;
            $clone->creatable = true;
        } else {
            $clone->customModifyForm = $config;
            $clone->modifiable = true;
        }

        return $clone;
    }

    /**
     * Configure the filter slide-over panel.
     *
     * @param  bool  $persistence  Offer a "Remember filters" toggle that persists
     *                             the active filter set to localStorage per user,
     *                             restoring it automatically on next visit.
     * @param  bool  $bookmarkFilters  Allow users to snapshot and name their current
     *                                 filter criteria, storing up to 10 named sets in
     *                                 localStorage per user for one-click re-application.
     */
    public function filterPanel(bool $persistence = false, bool $bookmarkFilters = false): self
    {
        $clone = clone $this;
        $clone->filterPersistence = $persistence;
        $clone->filterBookmarkFilters = $bookmarkFilters;

        return $clone;
    }

    public function column(Column $column): self
    {
        $this->columns[] = $column;

        return $this;
    }

    /**
     * Put the listed columns first in the requested order; unlisted columns
     * keep their declaration order. Unknown keys fail when the definition is built.
     *
     * @param  array<mixed>  $keys
     */
    public function columnOrder(array $keys): self
    {
        $normalizedKeys = [];
        foreach ($keys as $key) {
            if (! is_string($key) || trim($key) === '') {
                throw new \InvalidArgumentException('columnOrder() keys must be non-empty strings.');
            }
            $normalizedKeys[] = $key;
        }
        if (count($normalizedKeys) !== count(array_unique($normalizedKeys, SORT_STRING))) {
            throw new \InvalidArgumentException('columnOrder() keys must be unique.');
        }

        $clone = clone $this;
        $clone->columnOrder = $normalizedKeys;

        return $clone;
    }

    public function field(ArchitectField $field): self
    {
        $this->fields[] = $field;

        return $this;
    }

    public function filter(ArchitectFilter $filter): self
    {
        $this->filters[] = $filter;

        return $this;
    }

    /**
     * Register a custom filter control.
     *
     * This is a semantic alias of filter() that improves readability when
     * the filter uses a bespoke UI and/or custom apply logic.
     */
    public function customFilter(ArchitectFilter $filter): self
    {
        return $this->filter($filter);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    public function defaultFilters(array $values): self
    {
        $clone = clone $this;
        $clone->defaultFilters = $values;

        return $clone;
    }

    /**
     * Bind a toolbar's search and radio controls to this table's search and select filters.
     *
     * @param  array<array-key, mixed>  $mapping  e.g. ['search.query' => 'search', 'radio.status' => 'filter.status']
     */
    public function toolbarBinding(string $toolbarKey, array $mapping): self
    {
        if (trim($toolbarKey) === '' || $mapping === []) {
            throw new \InvalidArgumentException('TableBuilder: toolbar binding needs a key and mapped targets.');
        }
        $validated = [];
        foreach ($mapping as $source => $target) {
            if (! is_string($source) || ! is_string($target)
                || ! ((str_starts_with($source, 'search.') && strlen($source) > 7 && $target === 'search')
                    || (str_starts_with($source, 'radio.') && strlen($source) > 6 && str_starts_with($target, 'filter.') && strlen($target) > 7))) {
                throw new \InvalidArgumentException('TableBuilder: unsupported toolbar binding mapping.');
            }
            $validated[$source] = $target;
        }
        if (count(array_unique($validated)) !== count($validated)) {
            throw new \InvalidArgumentException('TableBuilder: toolbar binding targets must be distinct.');
        }

        $clone = clone $this;
        $clone->toolbarBinding = ['toolbar' => $toolbarKey, 'mapping' => $validated];

        return $clone;
    }

    /**
     * Enable archiving (soft deletion) for this table.
     *
     * @param  bool  $archivable  Whether archiving is enabled.
     * @param  bool  $reasonRequired  Whether a free-text reason must be provided when archiving.
     * @param  bool  $allowUnarchive  Show an Unarchive button on archived rows (default true).
     * @param  bool  $allowDelete  Show a permanent-delete button on archived rows (default false).
     *                             Independent of ->deletable() — does not require it to be set.
     */
    public function archivable(
        bool $archivable = true,
        bool $reasonRequired = false,
        bool $allowUnarchive = true,
        bool $allowDelete = false,
        bool $phraseRequired = false,
        ?string $confirmationPhrase = null,
    ): self {
        $clone = clone $this;
        $clone->archivable = $archivable;
        $clone->requiresDeletionReason = $reasonRequired;
        $clone->allowUnarchive = $allowUnarchive;
        $clone->allowDelete = $allowDelete;
        $clone->archivablePhraseRequired = $phraseRequired;
        $clone->archivablePhrase = $confirmationPhrase;

        return $clone;
    }

    /**
     * Require a deletion reason when archiving records.
     *
     * @deprecated Use archivable(reasonRequired: true) instead
     */
    public function requiresDeletionReason(bool $required = true): self
    {
        $clone = clone $this;
        $clone->requiresDeletionReason = $required;

        return $clone;
    }

    /**
     * Enable permanent deletion (hard delete) for this table.
     *
     * @param  bool  $deletable  Whether deletion is enabled
     * @param  bool  $reasonRequired  Whether a reason must be provided (opens a textarea)
     * @param  bool  $phraseRequired  Whether the user must type a phrase to confirm
     * @param  string|null  $confirmationPhrase  Fixed phrase to type; null = use the record's name/title
     */
    public function deletable(
        bool $deletable = true,
        bool $reasonRequired = false,
        bool $phraseRequired = false,
        ?string $confirmationPhrase = null,
    ): self {
        $clone = clone $this;
        $clone->deletable = $deletable;
        $clone->deletableReasonRequired = $reasonRequired;
        $clone->deletablePhraseRequired = $phraseRequired;
        $clone->deletablePhrase = $confirmationPhrase;

        return $clone;
    }

    /** @deprecated Use bulkActions() instead. */
    public function selectableRows(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->selectableRows = $enabled;

        return $clone;
    }

    /**
     * Declare all bulk actions for this table in a single call.
     *
     * Modern named-argument style (recommended):
     *   ->bulkActions(
     *       delete: true,
     *       archive: ['reasonRequired' => true],
     *       restore: true,
     *       export: ['options' => ['csv' => true, 'excel' => true]],
     *       copy: ['options' => ['clipboard' => true, 'markdown' => true]],
     *       email: true,
     *       status: ['options' => ['open', 'closed', 'pending']],
     *   )
     *
     * Legacy array style is still supported:
     *   ->bulkActions([
     *       'delete' => true,
     *       'archive' => ['reasonRequired' => true],
     *       'export' => ['options' => ['csv' => true, 'excel' => true]],
     *   ])
     *
     * False/null values are skipped. Implies selectableRows().
     * Unknown keys throw InvalidArgumentException.
     *
     * @param  array<string, bool|array<string, mixed>>|null  $config  Legacy positional array config
     * @param  bool|array<string, mixed>|null  $delete
     * @param  bool|array<string, mixed>|null  $archive
     * @param  bool|array<string, mixed>|null  $restore
     * @param  bool|array<string, mixed>|null  $export
     * @param  bool|array<string, mixed>|null  $copy
     * @param  bool|array<string, mixed>|null  $email
     * @param  bool|array<string, mixed>|null  $status
     */
    public function bulkActions(
        ?array $config = null,
        bool|array|null $delete = null,
        bool|array|null $archive = null,
        bool|array|null $restore = null,
        bool|array|null $export = null,
        bool|array|null $copy = null,
        bool|array|null $email = null,
        bool|array|null $status = null,
    ): self {
        $clone = clone $this;
        $clone->selectableRows = true;

        $normalized = $config ?? [];

        if ($delete !== null) {
            $normalized['delete'] = $delete;
        }
        if ($archive !== null) {
            $normalized['archive'] = $archive;
        }
        if ($restore !== null) {
            $normalized['restore'] = $restore;
        }
        if ($export !== null) {
            $normalized['export'] = $export;
        }
        if ($copy !== null) {
            $normalized['copy'] = $copy;
        }
        if ($email !== null) {
            $normalized['email'] = $email;
        }
        if ($status !== null) {
            $normalized['status'] = $status;
        }

        foreach ($normalized as $key => $options) {
            if ($options === false) {
                continue;
            }

            $opts = is_array($options) ? $options : [];
            $reasonRequired = (bool) ($opts['reasonRequired'] ?? false);

            $action = match ($key) {
                'delete' => $reasonRequired
                                 ? BulkDeleteAction::make()->withReasonRequired()
                                 : BulkDeleteAction::make(),
                'archive' => $reasonRequired
                                 ? BulkArchiveAction::make()->withReasonRequired()
                                 : BulkArchiveAction::make(),
                'restore' => BulkRestoreAction::make(),
                'export' => isset($opts['options'])
                                 ? BulkExportAction::make()->withOptions((array) $opts['options'])
                                 : BulkExportAction::make(),
                'copy' => isset($opts['options'])
                                 ? BulkCopyAction::make()->withOptions((array) $opts['options'])
                                 : BulkCopyAction::make(),
                'email' => BulkEmailAction::make(),
                'status' => isset($opts['options'])
                                 ? BulkStatusAction::make()->withOptions(array_values((array) $opts['options']))
                                 : BulkStatusAction::make(),
                default => throw new \InvalidArgumentException(
                    "TableBuilder: unknown bulk action key [{$key}]. "
                    .'Use customBulkAction() for custom actions.'
                ),
            };

            $clone->bulkActions[] = $action;
        }

        return $clone;
    }

    /**
     * Register a one-off custom bulk action.
     *
     * Implement ArchitectBulkAction for full control over key, label, icon,
     * colour, permission node, confirmation, and execution logic.
     * Implies selectableRows().
     */
    public function customBulkAction(ArchitectBulkAction $action): self
    {
        $clone = clone $this;
        $clone->selectableRows = true;
        $clone->bulkActions[] = $action;

        return $clone;
    }

    /**
     * Enable bulk permanent deletion for this table.
     *
     * @param  bool  $reasonRequired  Whether a reason must be provided
     * @param  bool  $phraseRequired  Whether the user must type a phrase to confirm
     * @param  string|null  $confirmationPhrase  Fixed phrase to type; null = ignored for bulk
     */
    public function bulkDelete(bool $reasonRequired = false, bool $phraseRequired = false, ?string $confirmationPhrase = null): self
    {
        $action = BulkDeleteAction::make();
        if ($reasonRequired) {
            $action = $action->withReasonRequired();
        }
        if ($phraseRequired) {
            $action = $action->withPhraseRequired($confirmationPhrase);
        }

        $clone = clone $this;
        $clone->selectableRows = true;
        // Replace any existing delete bulk action rather than duplicating it
        $clone->bulkActions = array_values(
            array_filter($clone->bulkActions, fn ($a) => $a->getKey() !== 'delete')
        );
        $clone->bulkActions[] = $action;

        return $clone;
    }

    /**
     * @deprecated Use ->customBulkAction($action) for custom actions or
     *             ->bulkActions(archive: true, export: true, ...) for built-ins.
     */
    public function bulkAction(ArchitectBulkAction $action): self
    {
        return $this->customBulkAction($action);
    }

    /**
     * Enable export with specified formats.
     *
     * @param  array<int, string>|bool  $formats  ['csv', 'excel', 'pdf', 'html'] or true for default ['csv']
     */
    public function exportable(array|bool $formats = true): self
    {
        $clone = clone $this;
        if ($formats === true) {
            $clone->exportFormats = ['csv'];
        } elseif ($formats === false) {
            $clone->exportFormats = [];
        } else {
            $clone->exportFormats = array_values($formats);
        }

        return $clone;
    }

    public function rowAction(RowAction $action): self
    {
        $this->rowActions[] = $action;

        return $this;
    }

    /**
     * Register a one-off custom row action.
     *
     * Implement ArchitectRowAction for full control over key, label, icon,
     * colour, permission node, confirmation, visibility, and the actual
     * handle() logic executed against that single row. Unlike rowAction()
     * (presentation-only — link, custom panel, or a raw browser event),
     * a custom row action's handle() runs real PHP and returns a
     * success/message result surfaced as an inline banner.
     */
    public function customRowAction(ArchitectRowAction $action): self
    {
        $clone = clone $this;
        $clone->customRowActions[] = $action;

        return $clone;
    }

    public function headerAction(HeaderAction $action): self
    {
        $this->headerActions[] = $action;

        return $this;
    }

    /**
     * @param  list<string>  $except  Field names to NOT carry over when cloning a record.
     */
    public function clonable(array $except = []): self
    {
        $clone = clone $this;
        $clone->clonable = true;
        $clone->clonableExcept = $except;

        return $clone;
    }

    public function auditable(bool $auditable = true): self
    {
        $clone = clone $this;
        $clone->auditable = $auditable;

        return $clone;
    }

    /**
     * Enable view/details navigation button.
     *
     * Adds a "View" row action that navigates to the record detail page.
     * Defaults: read permission, info color, external-link icon.
     *
     * @param  string|null  $url  Custom URL pattern (defaults to table-specific view route)
     */
    public function viewable(?string $url = null): self
    {
        $clone = clone $this;
        $clone->viewable = true;
        $clone->viewUrl = $url;

        return $clone;
    }

    public function documentation(string $url): self
    {
        $clone = clone $this;
        $clone->documentationUrl = $url;

        return $clone;
    }

    /**
     * Attach a ModuleNavigator to this table.
     *
     * The navigator is rendered above the table card (when position = 'top')
     * or in the appropriate position relative to it.
     * Pass null to remove a previously-set navigator.
     */
    public function navigator(?ArchitectNavigatorDefinition $navigator): self
    {
        $clone = clone $this;
        $clone->navigator = $navigator;

        return $clone;
    }

    /**
     * Suppress the automatic ID column that is otherwise prepended to every table.
     *
     * By default TableBuilder prepends a hidden-but-present `id` column so row
     * actions and edit flows always have the primary key available without
     * every definition having to declare it. Call ->hideId() on the rare
     * occasions where you want the column omitted entirely.
     */
    public function hideId(): self
    {
        $clone = clone $this;
        $clone->hideId = true;

        return $clone;
    }

    /**
     * Configure record creation mode and editable columns.
     *
     * @param  string  $mode  'inline' for in-place editing, 'slide-out' for slide-over panel, 'modal' for centered modal panel
     * @param  list<string>|null  $columns  Column keys that are editable (null = all columns with ->type())
     * @param  bool  $openInTab  Dispatch architect:open-record instead of the default create panel.
     * @param  string|null  $tabType  DynamicTabType key (required when $openInTab is true).
     * @param  string|null  $url  Fallback URL when no ModuleTabsManager is present.
     */
    public function create(
        string $mode,
        ?array $columns = null,
        bool $openInTab = false,
        ?string $tabType = null,
        ?string $url = null,
    ): self {
        $clone = clone $this;
        if (! in_array($mode, ['inline', 'slide-out', 'modal'], true)) {
            throw new \InvalidArgumentException("Create mode must be 'inline', 'slide-out', or 'modal', got '{$mode}'");
        }

        if ($mode === 'modal') {
            $clone->formMode = 'modal';
            $clone->createMode = 'slide-out';
        } else {
            $clone->createMode = $mode;
        }
        $clone->createColumns = $columns;
        $clone->creatable = true;
        $clone->createOpenInTab = $openInTab;
        $clone->createTabType = $tabType;
        $clone->createUrl = $url;

        return $clone;
    }

    /**
     * Configure record modification mode and editable columns.
     *
     * @param  string  $mode  'inline' for in-place editing, 'slide-out' for slide-over panel, 'modal' for centered modal panel
     * @param  list<string>|null  $columns  Column keys that are editable (null = all columns with ->type())
     * @param  bool  $openInTab  Dispatch architect:open-record instead of the default edit panel.
     * @param  string|null  $tabType  DynamicTabType key (required when $openInTab is true).
     * @param  string|null  $url  Fallback URL when no ModuleTabsManager is present.
     */
    public function modify(
        string $mode,
        ?array $columns = null,
        bool $openInTab = false,
        ?string $tabType = null,
        ?string $url = null,
    ): self {
        $clone = clone $this;
        if (! in_array($mode, ['inline', 'slide-out', 'modal'], true)) {
            throw new \InvalidArgumentException("Modify mode must be 'inline', 'slide-out', or 'modal', got '{$mode}'");
        }

        if ($mode === 'modal') {
            $clone->formMode = 'modal';
            $clone->modifyMode = 'slide-out';
        } else {
            $clone->modifyMode = $mode;
        }
        $clone->modifyColumns = $columns;
        $clone->modifiable = true;
        $clone->modifyOpenInTab = $openInTab;
        $clone->modifyTabType = $tabType;
        $clone->modifyUrl = $url;

        return $clone;
    }

    /**
     * Enable CSV import for this table.
     *
     * Renders an Import button in the engine toolbar (between Columns
     * and Export). Clicking it opens the ImportWizard Livewire modal.
     *
     * Each parameter maps directly to ImportDefinition; see that class
     * for the precise contract. The column keys listed in $columns must
     * exist on this table — build() throws LogicException otherwise so
     * mistakes surface at boot, not at first user interaction.
     *
     * @param  list<string>  $columns  Write keys eligible for import (declared order is the template order)
     * @param  string  $permission  Permission node required to open the wizard
     * @param  list<string>  $duplicateCheckColumns  Subset of $columns whose combined values define uniqueness
     * @param  array{attempts: int, period: string}  $rateLimitUser
     * @param  array{attempts: int, period: string}  $rateLimitUnion
     */
    public function importable(
        array $columns,
        string $permission,
        int $maxRecordsPerBatch = 500,
        int $maxFileSizeKb = 2048,
        bool $allowPartialImport = false,
        array $duplicateCheckColumns = [],
        array $rateLimitUser = ['attempts' => 3, 'period' => '24 hours'],
        array $rateLimitUnion = ['attempts' => 10, 'period' => '24 hours'],
        int $reversalWindowMinutes = 120,
    ): self {
        $this->importDefinition = new ImportDefinition(
            columns: $columns,
            permission: $permission,
            maxRecordsPerBatch: $maxRecordsPerBatch,
            maxFileSizeKb: $maxFileSizeKb,
            allowPartialImport: $allowPartialImport,
            duplicateCheckColumns: $duplicateCheckColumns,
            rateLimitUser: $rateLimitUser,
            rateLimitUnion: $rateLimitUnion,
            reversalWindowMinutes: $reversalWindowMinutes,
        );

        return $this;
    }

    /**
     * Render an alert banner above the table.
     *
     * Multiple calls stack vertically in declaration order. The engine
     * may also auto-emit defaults (e.g. "This table is view-only" when
     * neither create nor modify is enabled) — call ->suppressAutoAlerts()
     * to opt out of those.
     *
     * @param  string  $type  One of: info, success, warning, danger.
     */
    public function alert(string $type, string $message): self
    {
        if (! in_array($type, ['info', 'success', 'warning', 'danger'], true)) {
            throw new \InvalidArgumentException(
                "Alert type must be one of: info, success, warning, danger. Got '{$type}'"
            );
        }

        $this->alerts[] = ['type' => $type, 'message' => $message];

        return $this;
    }

    /**
     * Hide the search bar in the table toolbar.
     *
     * Useful for embedded tables where search is handled by the Supersearch
     * palette rather than the inline toolbar input.
     */
    public function hideSearchBar(bool $hide = true): self
    {
        $clone = clone $this;
        $clone->hideSearchBar = $hide;

        return $clone;
    }

    /**
     * Suppress auto-detected default alert banners (e.g. the read-only
     * notice rendered when neither create nor modify is enabled).
     */
    public function suppressAutoAlerts(bool $suppress = true): self
    {
        $clone = clone $this;
        $clone->suppressAutoAlerts = $suppress;

        return $clone;
    }

    /**
     * Poll the table at the given interval (seconds) so external changes
     * surface without a manual refresh.
     *
     * @param  int  $seconds  Poll interval; minimum 5s to avoid hammering the server.
     * @param  bool  $countdown  Render a live countdown badge next to the refresh control.
     * @param  string|null  $fingerprintOn  Optional column/key used to avoid full refresh when unchanged.
     */
    public function autoRefresh(int $seconds = 30, bool $countdown = false, ?string $fingerprintOn = null): self
    {
        $clone = clone $this;
        if ($seconds < 5) {
            throw new \InvalidArgumentException(
                "autoRefresh interval must be >= 5 seconds, got {$seconds}"
            );
        }

        if ($fingerprintOn !== null && trim($fingerprintOn) === '') {
            throw new \InvalidArgumentException('autoRefresh fingerprintOn must be a non-empty string when provided.');
        }

        $clone->autoRefreshSeconds = $seconds;
        $clone->autoRefreshCountdown = $countdown;
        $clone->autoRefreshFingerprintOn = $fingerprintOn !== null ? trim($fingerprintOn) : null;

        return $clone;
    }

    /**
     * Groups the rows under collapsible headers, each with its row count.
     *
     * $by is a column key ('status'): rows are ordered by it in the database, so a group is whole across pages (a group can
     * continue on the next page, and its header repeats). It can also be a dot path into the row ('customer.name') or a closure
     * that receives the row array and returns the group key (a month, a bucket, a computed value); those group the rows of the
     * page being shown, since the database cannot order by them.
     *
     * @param  string|Closure(array<string, mixed>): mixed  $by
     * @param  (Closure(string, Collection<int, array<string, mixed>>): mixed)|null  $label  Text for a group header, given its key and rows. Default: the key, or the option label of a select column.
     */
    public function groupBy(string|Closure $by, ?Closure $label = null): self
    {
        if (is_string($by) && trim($by) === '') {
            throw new \InvalidArgumentException('groupBy() needs a column key, a dot path or a closure.');
        }

        $clone = clone $this;
        $clone->grouping = new TableGrouping($by, $label, $this->grouping?->summary, $this->grouping->collapsedByDefault ?? false);

        return $clone;
    }

    /**
     * Something to show on each group header (a total, an average...). Receives the group's rows as a collection of arrays,
     * and the group key. It sees only the rows on the page being shown. May return a string, number or Htmlable.
     *
     * @param  Closure(Collection<int, array<string, mixed>>, string): mixed  $summary
     */
    public function groupSummary(Closure $summary): self
    {
        $clone = clone $this;
        $clone->grouping = ($this->grouping ?? throw new \LogicException('TableBuilder: call groupBy() before groupSummary().'))->with(null, $summary, $this->grouping->collapsedByDefault);

        return $clone;
    }

    /**
     * Whether groups start collapsed. A user's own choices (open or closed, per group) are remembered in their browser, the way
     * column visibility is.
     */
    public function collapsedByDefault(bool $collapsed = true): self
    {
        $clone = clone $this;
        $clone->grouping = ($this->grouping ?? throw new \LogicException('TableBuilder: call groupBy() before collapsedByDefault().'))->with(null, null, $collapsed);

        return $clone;
    }

    /**
     * Keeps the table fresh: re-reads it every $seconds, but only while the browser tab is visible and online (when it comes
     * back it catches up at once), waits longer after failed refreshes, holds off while a row is being edited or the pointer is
     * down, and shows "Updated 12 s ago" with a pause button next to the refresh control.
     *
     * It replaces autoRefresh(); use one or the other.
     *
     * @param  int  $seconds  Seconds between refreshes; 5 or more.
     * @param  bool  $pauseWhenHidden  Stop asking while the tab is hidden.
     * @param  bool  $indicator  Show the "Updated just now" text and pause button.
     * @param  string|null  $fingerprintOn  As for autoRefresh(): skip the redraw when the data has not changed.
     */
    public function liveRefresh(int $seconds = 30, bool $pauseWhenHidden = true, bool $indicator = true, ?string $fingerprintOn = null): self
    {
        $clone = clone $this;
        $clone->liveRefresh = LiveRefresh::make($seconds, $pauseWhenHidden, $indicator, $fingerprintOn);

        return $clone;
    }

    /**
     * Opens a row's own actions as a menu when it is right-clicked, long-pressed, or has Shift+F10 pressed inside it.
     *
     * The menu is built from the action buttons the row already shows (so permissions, visibility and confirmations
     * behave exactly as with the buttons) and choosing an item presses that button. It adds a way in, it does not
     * replace the buttons; Shift + right-click still opens the browser's own menu.
     */
    public function rowContextMenu(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->rowContextMenu = $enabled;

        return $clone;
    }

    /**
     * Keep the create form panel open after a successful save and clear
     * its fields so the operator can immediately enter the next record.
     *
     * Has no effect on the modify form — edits always close the panel.
     */
    public function persistOnCreate(bool $persist = true): self
    {
        $clone = clone $this;
        $clone->persistOnCreate = $persist;

        return $clone;
    }

    /**
     * Configure the records-per-page selector in the pagination footer.
     *
     * @deprecated Use paginate() instead.
     *
     * @param  int  $default  Initial page size (must be in $options).
     * @param  list<int>  $options  Ordered list of selectable sizes.
     *                              Pass an empty array to hide the selector.
     */
    public function perPage(int $default = 25, array $options = [25, 50, 100]): self
    {
        $clone = clone $this;
        if ($options !== [] && ! in_array($default, $options, true)) {
            throw new \InvalidArgumentException(
                "perPage default ({$default}) must be present in the options list."
            );
        }

        $clone->defaultPerPage = $default;
        $clone->perPageOptions = $options;

        return $clone;
    }

    /**
     * Set the table scroll behaviour.
     *
     * - 'page'      — table scrolls with the page; no height constraint.
     * - 'container' — table body has a fixed visible height and scrolls
     *                 independently of the page. Default when paginate() is called.
     * - 'static'    — no scroll; all rows rendered inline. Default when
     *                 paginate() is not called.
     */
    public function scroll(string $mode): self
    {
        if (! in_array($mode, ['page', 'container', 'static'], true)) {
            throw new \InvalidArgumentException(
                "scroll() mode must be 'page', 'container', or 'static'. Got '{$mode}'"
            );
        }

        $clone = clone $this;
        $clone->scrollMode = $mode;

        return $clone;
    }

    /**
     * Configure pagination.
     *
     * When not called the table loads all records without a pagination footer
     * (equivalent to scroll mode 'static'). Only use for small datasets.
     *
     * @param  int  $perPage  Records fetched and shown per page.
     * @param  int|null  $visibleRows  For 'container' scroll: number of body rows
     *                                 visible before the container scrolls. Null = no cap.
     * @param  list<int>  $perPageOptions  Per-page selector options shown in the footer.
     *                                     Empty array (default) hides the selector.
     */
    public function paginate(int $perPage, ?int $visibleRows = null, array $perPageOptions = []): self
    {
        if ($perPageOptions !== [] && ! in_array($perPage, $perPageOptions, true)) {
            throw new \InvalidArgumentException(
                "paginate() default ({$perPage}) must be present in \$perPageOptions."
            );
        }

        $clone = clone $this;
        $clone->isPaginated = true;
        $clone->defaultPerPage = $perPage;
        $clone->perPageOptions = $perPageOptions;
        $clone->visibleRows = $visibleRows;

        // Default scroll to 'container' unless already explicitly set via scroll().
        if ($clone->scrollMode === null) {
            $clone->scrollMode = 'container';
        }

        return $clone;
    }

    /**
     * Keep only the current viewport's rows attached to the table body.
     *
     * Virtual rows are read-only and page-local. Existing row markup is retained
     * while it leaves the viewport, so permission-filtered values, selection,
     * filters, sorting, pagination, exports and live refresh keep their normal
     * server-side behavior.
     */
    public function virtualizeRows(int $rowHeight = 48, int $overscan = 8, int $maxRows = 40): self
    {
        if ($rowHeight < 24 || $rowHeight > 512) {
            throw new \InvalidArgumentException("virtualizeRows() row height must be between 24 and 512 pixels, got {$rowHeight}.");
        }
        if ($overscan < 0 || $overscan > 8) {
            throw new \InvalidArgumentException("virtualizeRows() overscan must be between 0 and 8 rows per side, got {$overscan}.");
        }
        if ($maxRows < 1 || $maxRows > 40) {
            throw new \InvalidArgumentException("virtualizeRows() maxRows must be between 1 and 40, got {$maxRows}.");
        }

        $clone = clone $this;
        $clone->virtualizeRows = true;
        $clone->virtualizedRowHeight = $rowHeight;
        $clone->virtualizedOverscan = $overscan;
        $clone->virtualizedMaxRows = $maxRows;

        return $clone;
    }

    public function emptyState(?string $title = null, ?string $description = null): self
    {
        $clone = clone $this;
        $clone->emptyState = [
            'title' => $title === null || trim($title) === '' ? null : trim($title),
            'description' => $description === null || trim($description) === '' ? null : trim($description),
        ];

        return $clone;
    }

    /**
     * Add an expandable row panel rendered from a host Blade view.
     * The view receives the current row as `$row`.
     */
    public function detailsView(string $view): self
    {
        if (trim($view) === '') {
            throw new \InvalidArgumentException('detailsView() requires a non-empty Blade view name.');
        }

        $clone = clone $this;
        $clone->detailsView = trim($view);

        return $clone;
    }

    /**
     * Display parent/child rows from the current page as a collapsible hierarchy.
     */
    public function hierarchicalRows(string $parentKey = 'parent_id'): self
    {
        if (trim($parentKey) === '' || $parentKey === 'id') {
            throw new \InvalidArgumentException("hierarchicalRows() requires a non-empty parent key other than 'id'.");
        }

        $clone = clone $this;
        $clone->hierarchyParentKey = trim($parentKey);

        return $clone;
    }

    /**
     * Control row-level animations: enter transition, save flash, and
     * pending-delete / pending-archive state highlights.
     *
     * Pass false to disable all row animations on this table.
     * Respects the global config('architect.animations') master switch.
     */
    public function animateRows(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->animateRows = $enabled;

        return $clone;
    }

    /**
     * Control form panel transition animations (slide-over and modal).
     *
     * Pass false to use instant open/close with no transition on this table.
     */
    public function animatePanels(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->animatePanels = $enabled;

        return $clone;
    }

    /**
     * Control whether validation error banners shake when they appear
     * or re-trigger (e.g. repeated failed submits).
     *
     * Pass false to render error banners without the shake animation.
     */
    public function animateErrors(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->animateErrors = $enabled;

        return $clone;
    }

    /**
     * Control the button press micro-interaction (scale-down on :active)
     * for all buttons rendered within this table component.
     *
     * Pass false to disable the press effect on this table's buttons.
     */
    public function animateButtons(bool $enabled = true): self
    {
        $clone = clone $this;
        $clone->animateButtons = $enabled;

        return $clone;
    }

    public function build(): ArchitectTableDefinition
    {
        if ($this->dataModelClass === null) {
            throw new \LogicException('TableBuilder: model() is required');
        }

        if ($this->permissions === null && $this->policy === null) {
            throw new \LogicException('TableBuilder: permissions() or policy() is required');
        }

        if ($this->grouping !== null && is_string($this->grouping->by) && ! str_contains($this->grouping->by, '.')) {
            $known = array_map(fn (Column $column): string => $column->getKey(), $this->columns);

            if (! in_array($this->grouping->by, $known, true)) {
                throw new \LogicException("TableBuilder: groupBy('{$this->grouping->by}') is not one of the table's columns; add the column, or group by a closure or a dot path.");
            }
        }

        if ($this->liveRefresh !== null && $this->autoRefreshSeconds !== null) {
            throw new \LogicException('TableBuilder: liveRefresh() replaces autoRefresh(); use one or the other.');
        }

        if ($this->virtualizeRows) {
            $this->assertVirtualizedRowsCompatible();
        }

        if ($this->formMode === 'wizard') {
            if ($this->creatable && $this->customCreateForm === null) {
                throw new \LogicException("TableBuilder: formMode('wizard') requires customForm(for: 'create', ...) when create flow is enabled.");
            }

            if ($this->modifiable && $this->customModifyForm === null) {
                throw new \LogicException("TableBuilder: formMode('wizard') requires customForm(for: 'modify', ...) when modify flow is enabled.");
            }
        }

        if ($this->customCreateForm !== null) {
            $this->assertCustomFormDefinitionCompatibility($this->customCreateForm, 'create');
        }

        if ($this->customModifyForm !== null) {
            $this->assertCustomFormDefinitionCompatibility($this->customModifyForm, 'modify');
        }

        /** @var class-string<ArchitectDataModel> $dataModelClass */
        $dataModelClass = $this->dataModelClass;
        $permissions = $this->permissions ?? PermissionMap::none();

        // Collect filters from columns (inline) and merge with standalone filters
        $allFilters = $this->filters;
        foreach ($this->columns as $column) {
            $filter = $column->getFilter();
            if ($filter !== null) {
                $allFilters[] = $filter;
            }
        }

        $this->assertUniqueFilterNames($allFilters);
        foreach ($this->toolbarBinding['mapping'] ?? [] as $target) {
            if (! str_starts_with($target, 'filter.')) {
                continue;
            }
            $filterName = substr($target, 7);
            $matches = array_filter($allFilters, static fn (ArchitectFilter $filter): bool => $filter->name() === $filterName);
            $filter = reset($matches);
            if (! $filter instanceof SelectFilter) {
                throw new \LogicException("TableBuilder: toolbar filter '{$filterName}' must be a declared select filter.");
            }
        }

        // Auto-add row actions for clonable and auditable features
        $rowActions = $this->rowActions;

        // Auto-add clone row action if clonable is enabled
        if ($this->clonable) {
            $rowActions[] = RowAction::make('clone')
                ->label('Clone Record')
                ->icon('fas fa-copy')
                ->permission($permissions->create)
                ->color('info');
        }

        // Auto-add audit trail row action if auditable is enabled
        if ($this->auditable) {
            $rowActions[] = RowAction::make('audit')
                ->label('View Audit Trail')
                ->icon('fas fa-history')
                ->permission($permissions->modify)
                ->newWindow();
        }

        // Auto-add view row action if viewable is enabled
        if ($this->viewable) {
            $viewAction = RowAction::make('view')
                ->label('View Details')
                ->icon('fas fa-external-link')
                ->permission($permissions->read)
                ->color('info');

            if ($this->viewUrl !== null) {
                $viewAction->url($this->viewUrl);
            }

            $rowActions[] = $viewAction;
        }

        // Prepend implicit ID column unless suppressed or already explicitly defined.
        $columns = $this->columns;
        $hasIdColumn = array_filter($columns, fn (Column $c): bool => $c->getKey() === 'id') !== [];
        if (! $this->hideId && ! $hasIdColumn) {
            array_unshift($columns, Column::make('id')->label('ID')->sortable('asc'));
        }

        if ($this->columnOrder !== []) {
            $known = array_map(static fn (Column $column): string => $column->getKey(), $columns);
            $unknown = array_values(array_diff($this->columnOrder, $known));
            if ($unknown !== []) {
                throw new \LogicException('TableBuilder: columnOrder() contains unknown column keys: '.implode(', ', $unknown).'.');
            }

            $positions = array_flip($this->columnOrder);
            usort($columns, static fn (Column $left, Column $right): int => (
                ($positions[$left->getKey()] ?? PHP_INT_MAX) <=> ($positions[$right->getKey()] ?? PHP_INT_MAX)
            ));
        }

        $this->assertHeaderGroupsContiguous($columns);
        $this->assertFixedColumnsCompatible($columns);
        $this->assertHierarchicalRowsCompatible();
        $this->assertMergedColumnsCompatible($columns);

        // Validate import definition column references against the
        // table's actual columns. Doing this here gives a boot-time
        // failure for typos rather than a 500 the first time an admin
        // clicks the Import button.
        if ($this->importDefinition !== null) {
            $columnsKeyed = [];
            foreach ($columns as $col) {
                $columnsKeyed[$col->getKey()] = $col;
            }
            // Throws LogicException on unknown column key.
            $this->importDefinition->getImportColumns($columnsKeyed);
        }

        return new ArchitectTableDefinition(
            title: $this->title,
            pageTitle: $this->pageTitle,
            breadcrumbs: $this->breadcrumbs,
            breadcrumbMode: $this->breadcrumbMode,
            breadcrumbAutoIncludeHome: $this->breadcrumbAutoIncludeHome,
            breadcrumbAutoHomeTitle: $this->breadcrumbAutoHomeTitle,
            breadcrumbAutoHomeUrl: $this->breadcrumbAutoHomeUrl,
            breadcrumbAutoIncludeCurrent: $this->breadcrumbAutoIncludeCurrent,
            dataModelClass: $dataModelClass,
            permissions: $permissions,
            creatable: $this->creatable,
            modifiable: $this->modifiable,
            createOpenInTab: $this->createOpenInTab,
            createTabType: $this->createTabType,
            createUrl: $this->createUrl,
            modifyOpenInTab: $this->modifyOpenInTab,
            modifyTabType: $this->modifyTabType,
            modifyUrl: $this->modifyUrl,
            formMode: $this->formMode,
            filterPersistence: $this->filterPersistence,
            filterBookmarkFilters: $this->filterBookmarkFilters,
            columns: $columns,
            fields: $this->fields,
            filters: $allFilters,
            defaultFilters: $this->defaultFilters,
            archivable: $this->archivable,
            requiresDeletionReason: $this->requiresDeletionReason,
            allowUnarchive: $this->allowUnarchive,
            allowDelete: $this->allowDelete,
            deletable: $this->deletable,
            deletableReasonRequired: $this->deletableReasonRequired,
            deletablePhraseRequired: $this->deletablePhraseRequired,
            deletablePhrase: $this->deletablePhrase,
            archivablePhraseRequired: $this->archivablePhraseRequired,
            archivablePhrase: $this->archivablePhrase,
            animateRows: $this->animateRows,
            animatePanels: $this->animatePanels,
            animateErrors: $this->animateErrors,
            animateButtons: $this->animateButtons,
            selectableRows: $this->selectableRows,
            bulkActions: $this->bulkActions,
            exportFormats: $this->exportFormats,
            clonable: $this->clonable,
            clonableExcept: $this->clonableExcept,
            auditable: $this->auditable,
            documentationUrl: $this->documentationUrl,
            rowActions: $rowActions,
            customRowActions: $this->customRowActions,
            headerActions: $this->headerActions,
            createMode: $this->createMode,
            createColumns: $this->createColumns,
            modifyMode: $this->modifyMode,
            modifyColumns: $this->modifyColumns,
            customCreateForm: $this->customCreateForm,
            customModifyForm: $this->customModifyForm,
            importDefinition: $this->importDefinition,
            alerts: $this->alerts,
            suppressAutoAlerts: $this->suppressAutoAlerts,
            hideSearchBar: $this->hideSearchBar,
            autoRefreshSeconds: $this->autoRefreshSeconds,
            autoRefreshCountdown: $this->autoRefreshCountdown,
            autoRefreshFingerprintOn: $this->autoRefreshFingerprintOn,
            persistOnCreate: $this->persistOnCreate,
            perPageOptions: $this->perPageOptions,
            defaultPerPage: $this->defaultPerPage,
            navigator: $this->navigator,
            headerSection: null,
            scrollMode: $this->scrollMode ?? 'static',
            visibleRows: $this->visibleRows,
            isPaginated: $this->isPaginated,
            rowContextMenu: $this->rowContextMenu,
            liveRefresh: $this->liveRefresh,
            grouping: $this->grouping,
            policy: $this->policy,
            resource: $this->resource,
            approval: $this->approval,
            exportQueue: $this->exportQueue,
            bulkQueue: $this->bulkQueue,
            importQueue: $this->importQueue,
            webhooks: array_map(fn (TableWebhook $hook): TableWebhook => $hook->secrets !== [] ? $hook : new TableWebhook($hook->url, $hook->events, $this->webhookSecrets, $hook->headers, $hook->only, $hook->except, $hook->name), $this->webhooks),
            virtualizeRows: $this->virtualizeRows,
            virtualizedRowHeight: $this->virtualizedRowHeight,
            virtualizedOverscan: $this->virtualizedOverscan,
            virtualizedMaxRows: $this->virtualizedMaxRows,
            emptyState: $this->emptyState,
            columnOrder: $this->columnOrder,
            detailsView: $this->detailsView,
            hierarchyParentKey: $this->hierarchyParentKey,
            toolbarBinding: $this->toolbarBinding,
        );
    }

    private function assertVirtualizedRowsCompatible(): void
    {
        if (! $this->isPaginated) {
            throw new \LogicException('TableBuilder: virtualizeRows() requires paginate() so the virtual window is bounded to one page.');
        }

        if ($this->modifiable) {
            throw new \LogicException('TableBuilder: virtualizeRows() requires modifiable(false); inline edits need variable-height rows.');
        }

        if ($this->grouping !== null) {
            throw new \LogicException('TableBuilder: virtualizeRows() cannot be combined with groupBy(); collapsed groups do not have a fixed row height.');
        }

        if ($this->detailsView !== null) {
            throw new \LogicException('TableBuilder: virtualizeRows() cannot be combined with detailsView(); expanded rows have variable height.');
        }

        if (
            $this->rowActions !== []
            || $this->customRowActions !== []
            || $this->clonable
            || $this->auditable
            || $this->viewable
            || $this->archivable
            || $this->deletable
            || $this->rowContextMenu
        ) {
            throw new \LogicException('TableBuilder: virtualizeRows() supports read-only rows without row actions, archive/delete controls or row context menus.');
        }
    }

    /**
     * @param  list<Column>  $columns
     */
    private function assertHeaderGroupsContiguous(array $columns): void
    {
        $closedGroups = [];
        $activeGroup = null;

        foreach ($columns as $column) {
            $group = $column->getHeaderGroup();
            if ($group === $activeGroup) {
                continue;
            }

            if ($activeGroup !== null) {
                $closedGroups[$activeGroup] = true;
            }
            if ($group !== null && isset($closedGroups[$group])) {
                throw new \LogicException("TableBuilder: headerGroup('{$group}') columns must be adjacent after column ordering.");
            }

            $activeGroup = $group;
        }
    }

    /**
     * @param  list<Column>  $columns
     */
    private function assertFixedColumnsCompatible(array $columns): void
    {
        $fixedPositions = ['start' => [], 'end' => []];

        foreach ($columns as $index => $column) {
            $position = $column->getFixedPosition();
            if ($position === null) {
                continue;
            }

            if ($column->getHeaderGroup() !== null) {
                throw new \LogicException('TableBuilder: fixed columns cannot use headerGroup(); grouped header cells span multiple columns.');
            }

            $fixedPositions[$position][] = $index;
        }

        foreach ($fixedPositions as $position => $indexes) {
            if (count($indexes) > 1 && $indexes !== range($indexes[0], $indexes[0] + count($indexes) - 1)) {
                throw new \LogicException("TableBuilder: fixed('{$position}') columns must be adjacent after column ordering.");
            }
        }

        if (
            $fixedPositions['start'] !== []
            && $fixedPositions['end'] !== []
            && $fixedPositions['start'][0] > $fixedPositions['end'][0]
        ) {
            throw new \LogicException("TableBuilder: fixed('start') must appear before fixed('end') after column ordering.");
        }
    }

    private function assertHierarchicalRowsCompatible(): void
    {
        if ($this->hierarchyParentKey === null) {
            return;
        }

        if ($this->grouping !== null) {
            throw new \LogicException('TableBuilder: hierarchicalRows() cannot be combined with groupBy().');
        }

        if ($this->virtualizeRows) {
            throw new \LogicException('TableBuilder: hierarchicalRows() cannot be combined with virtualizeRows().');
        }
    }

    /**
     * @param  list<Column>  $columns
     */
    private function assertMergedColumnsCompatible(array $columns): void
    {
        $mergedColumns = array_values(array_filter(
            $columns,
            static fn (Column $column): bool => $column->mergesAdjacentRows(),
        ));

        if ($mergedColumns === []) {
            return;
        }

        if ($this->virtualizeRows || $this->detailsView !== null || $this->hierarchyParentKey !== null || $this->grouping !== null) {
            throw new \LogicException('TableBuilder: mergeAdjacent() cannot be combined with row virtualization, detailsView(), hierarchicalRows() or groupBy().');
        }

        foreach ($mergedColumns as $column) {
            if ($column->isEditable() || $column->isToggleable()) {
                throw new \LogicException("TableBuilder: mergeAdjacent() requires a read-only display column; [{$column->getKey()}] is interactive.");
            }
        }
    }

    private function assertCustomFormDefinitionCompatibility(CustomForm $customForm, string $for): void
    {
        $definitionClass = $customForm->definitionClass;
        $definition = $definitionClass::definition();

        if (! ($definition instanceof ArchitectFormDefinition || $definition instanceof ArchitectWizardDefinition)) {
            throw new \LogicException(
                "TableBuilder: customForm(for: '{$for}') definition [{$definitionClass}] must return ArchitectFormDefinition or ArchitectWizardDefinition from static definition()."
            );
        }

        if ($this->formMode === 'wizard' && ! ($definition instanceof ArchitectWizardDefinition)) {
            throw new \LogicException(
                "TableBuilder: formMode('wizard') requires customForm(for: '{$for}') definition [{$definitionClass}] to return ArchitectWizardDefinition."
            );
        }
    }

    /**
     * @param  list<ArchitectFilter>  $filters
     */
    private function assertUniqueFilterNames(array $filters): void
    {
        $seen = [];
        $duplicates = [];

        foreach ($filters as $filter) {
            $name = $filter->name();

            if (isset($seen[$name])) {
                $duplicates[$name] = true;

                continue;
            }

            $seen[$name] = true;
        }

        if ($duplicates === []) {
            return;
        }

        throw new \InvalidArgumentException(
            'TableBuilder: duplicate filter names detected: '.implode(', ', array_keys($duplicates)).'. Filter names must be unique.'
        );
    }
}
