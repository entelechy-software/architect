<?php

use Entelechy\Architect\Permissions\AllowAllPermissionResolver;
use Entelechy\Architect\Tenancy\NullTenantResolver;

return [
    'mcp' => [
        'enabled' => env('ARCHITECT_MCP_ENABLED', false),
        'definition_paths' => [],
    ],

    'setup' => [
        'initialized' => false,
        'version' => 1,
        'locks' => [
            // hard: cannot be changed after init without --break-glass
            'hard' => ['persistence_mode', 'tenancy_mode', 'state_table'],
            // soft: can be changed with --force-reconfigure
            'soft' => ['state_connection', 'auth_guard'],
        ],
        'chosen' => [
            'persistence_mode' => null, // localStorage | database
            'tenancy_mode' => null,     // single | multi
            'state_table' => null,
            'state_connection' => null, // null = default db connection
            'auth_guard' => null,
        ],
    ],

    'auth_guard' => env('ARCHITECT_AUTH_GUARD', 'web'),

    /*
    |--------------------------------------------------------------------------
    | Permissions
    |--------------------------------------------------------------------------
    | `resolver` answers "may this user do <node>?" for every builder. Built in:
    |
    |   AllowAllPermissionResolver  (default) everything is allowed
    |   RolePermissionResolver      answers from the `roles` below
    |   GatePermissionResolver      asks Laravel's Gate (Gate::define(), Spatie, ...)
    |
    | or your own PermissionResolver. `inner` is what RolePermissionResolver asks
    | while no roles are defined and for per-record questions (default
    | AllowAllPermissionResolver; GatePermissionResolver lets your policies decide
    | per record).
    |
    */
    'permissions' => [
        'resolver' => AllowAllPermissionResolver::class,
        'inner' => null,
    ],

    /*
    |--------------------------------------------------------------------------
    | Roles
    |--------------------------------------------------------------------------
    | Named bundles of permission nodes. `invoices.*` covers every node that
    | starts `invoices.`, `*` covers all, and a pattern with a leading `!` denies
    | (a denial beats any grant). A role can inherit others. Who holds a role comes
    | from Architect::resolveRolesUsing(), the user implementing HasRoles, a
    | Spatie-style getRoleNames(), or a `roles` / `role` attribute on the user.
    |
    |   'definitions' => [
    |       'support-agent' => ['permissions' => ['tickets.*', 'members.view']],
    |       'billing-admin' => [
    |           'label'       => 'Billing Admin',
    |           'permissions' => ['invoices.*', '!invoices.delete'],
    |           'inherits'    => ['support-agent'],
    |       ],
    |   ],
    |
    | They take effect once `permissions.resolver` is RolePermissionResolver.
    | `gate` also makes Laravel's own Gate (`$user->can()`, `@can`) honour them.
    | Problems are listed by `php artisan architect:doctor`.
    |
    */
    'roles' => [
        'definitions' => [],
        'gate' => false,
    ],

    /*
    |--------------------------------------------------------------------------
    | Governance, consent and approvals
    |--------------------------------------------------------------------------
    |
    | `connection` is the database connection for the architect_consents and
    | architect_approvals tables (null: the default connection). Run the package
    | migrations to create them.
    |
    | governance.policies: organisation-wide rules over table actions, by
    | pattern. Each entry:
    |
    |   'business-hours' => [
    |       'applies_to' => ['*.delete', '*.archive'],   // `resource.verb` patterns
    |       'except'     => [],
    |       'hours'      => ['09:00', '18:00'],          // allowed window
    |       'days'       => ['mon', 'tue', 'wed', 'thu', 'fri'],
    |       'timezone'   => 'Europe/London',
    |       'exempt_roles' => ['admin'],
    |       'unless_can'   => 'governance.bypass',
    |       'requires_consent' => ['data-processing'],
    |       'rule'       => App\Rules\MyRule::class,    // invokable class (a closure cannot be config-cached)
    |       'message'    => 'Destructive actions are only allowed in business hours.',
    |       'mode'       => 'enforce',                   // or 'report': log and allow
    |       'needs_record' => false,                     // only ask about a real record
    |   ],
    |
    | consent.policies: the consent policies people can agree to.
    |
    |   'marketing-emails' => ['label' => 'Marketing emails', 'version' => '2024-01',
    |                          'text' => 'I agree to receive...', 'url' => '/privacy'],
    |
    | Approvals need no settings: a table asks for them with ->requiresApproval().
    |
    */
    'governance' => [
        'connection' => null,
        'policies' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Queues and webhooks
    |--------------------------------------------------------------------------
    |
    | `integrations.connection` is the database connection for the tables the
    | queued exports and the webhooks keep (architect_queued_exports,
    | architect_webhook_deliveries); null is the default connection.
    |
    | queues: where Architect's own jobs run (`connection`, `queue`; null is the
    | application's default) and how queued exports are kept:
    |   disk / directory     where the generated files go
    |   expire_after_days    how long a file can be downloaded (then
    |                        `architect:exports:prune` removes it)
    |   max_rows             the most rows one queued export holds
    |   prune_schedule       run the daily prune of expired export files and
    |                        old webhook deliveries from the scheduler
    | queues.imports: `disk` and `directory` for a queued import's rows.
    |
    */
    'integrations' => [
        'connection' => null,
    ],

    'queues' => [
        'connection' => null,
        'queue' => null,
        'exports' => [
            'disk' => 'local',
            'directory' => 'architect/exports',
            'expire_after_days' => 7,
            'max_rows' => 100000,
            'prune_schedule' => true,
        ],
        // Where a queued import keeps its checked rows until the job reads them (default: the exports disk).
        'imports' => [
            'disk' => null,
            'directory' => 'architect/imports',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhooks
    |--------------------------------------------------------------------------
    |
    | Signed event payloads sent to other systems, from the queue. A table can
    | declare its own (->webhook(url, events: [...])); endpoints declared here, or
    | with Architect::webhooks()->define(), receive any event they name by
    | `resource.event` pattern (`orders.created`, `orders.*`, `*.deleted`).
    |
    |   'endpoints' => [
    |       'billing' => [
    |           'url'     => env('BILLING_WEBHOOK_URL'),
    |           'events'  => ['invoices.created', 'invoices.updated'],
    |           'secret'  => env('BILLING_WEBHOOK_SECRET'),   // or a list, to rotate
    |           'headers' => ['X-Tenant' => 'acme'],
    |           'only'    => ['id', 'total'],                  // payload columns (optional)
    |           'enabled' => true,
    |       ],
    |   ],
    |
    | timeout        seconds to wait for the receiver
    | backoff        seconds before each retry; its length + 1 is the attempts
    | allow_http     allow plain http URLs (also allowed in `http_environments`: local, testing)
    | allow_private_hosts  allow hosts that resolve to private or loopback addresses
    | keep_days      how long `architect:webhooks:prune` keeps deliveries
    | tolerance      seconds a signature's timestamp may differ, when verifying
    | permission     the permission node for the delivery log's Redeliver button
    |
    */
    'webhooks' => [
        'endpoints' => [],
        'timeout' => 10,
        'backoff' => [10, 60, 300, 900, 3600],
        'allow_http' => false,
        'http_environments' => ['local', 'testing'],
        'allow_private_hosts' => false,
        'keep_days' => 30,
        'tolerance' => 300,
        'permission' => 'architect.webhooks.manage',
    ],

    'consent' => [
        'policies' => [],
        // Keep the visitor's IP address and user agent with each consent. Off by default: both are personal data.
        'record_request_details' => false,
    ],

    'lookup_route' => 'architect.lookup',

    'table' => [
        'per_page' => 25,
        'per_page_options' => [10, 25, 50, 100],
        'empty_state_text' => 'No records found.',
        'search_debounce' => 400,
    ],

    'asset_version' => env('ARCHITECT_ASSET_VERSION', '1'),

    'toast' => [
        'position' => 'bottom-right',
        'duration' => 4000,
    ],

    /*
    |--------------------------------------------------------------------------
    | Progress notifications
    |--------------------------------------------------------------------------
    | Live status of long-running jobs (Architect::progress()). A job writes a
    | row to architect_progress; <livewire:architect-progress-notifications />
    | polls it. Old rows are removed by `php artisan model:prune`.
    |
    |   enabled                   Master switch; false makes send() a no-op and hides the tray.
    |   poll_interval             Seconds between polls while a job is running.
    |   idle_poll_interval        Seconds between polls when nothing is running (to notice new jobs).
    |   throttle_ms               Minimum milliseconds between running updates written by one process.
    |   complete_visible_seconds  How long a finished job stays in the tray (failures stay until dismissed).
    |   stale_after_minutes       A running job not updated for this long is shown as stalled.
    |   retention_hours           Rows older than this are pruned.
    |   max_items                 Most entries shown at once.
    |   position                  Tray corner: bottom-left, bottom-right, top-left, top-right.
    |
    */
    'progress' => [
        'enabled' => true,
        'poll_interval' => 2,
        'idle_poll_interval' => 15,
        'throttle_ms' => 500,
        'complete_visible_seconds' => 30,
        'stale_after_minutes' => 10,
        'retention_hours' => 24,
        'max_items' => 5,
        'position' => 'bottom-left',
    ],

    /*
    |--------------------------------------------------------------------------
    | Live refresh
    |--------------------------------------------------------------------------
    | Defaults for `liveRefresh()` on tables, dashboards and calendars.
    |
    |   min_seconds          Shortest interval a builder may ask for.
    |   max_backoff_seconds  After failed refreshes the wait doubles, up to this many seconds.
    */
    'live_refresh' => [
        'min_seconds' => 5,
        'max_backoff_seconds' => 300,
    ],

    'notifications' => [
        'driver' => 'database',
        'polling_interval' => '30s',
        'centre_max_items' => 50,
    ],

    'playground' => [
        'enabled' => env('ARCHITECT_PLAYGROUND', false),
    ],

    // Null preserves Flatpickr's existing global locale. Set a supported Flatpickr
    // locale identifier, such as 'fr', for Architect date pickers per request.
    'date_picker_locale' => null,

    /*
    |--------------------------------------------------------------------------
    | Animations
    |--------------------------------------------------------------------------
    | Switch for supported opt-in animations such as table effects, metric
    | count-up and typed text. It does not disable every CSS or JS animation.
    | Individual animations can also be controlled per-definition via the
    | ->animateRows(), ->animatePanels(), ->animateErrors(), ->animateButtons()
    | methods on TableBuilder, and ->countUp() on MetricCard.
    |
    | Reduced-motion support is being audited across the package.
    |
    */
    'animations' => true,

    /*
    |--------------------------------------------------------------------------
    | Focus ring
    |--------------------------------------------------------------------------
    | Every interactive Architect element shows a keyboard focus ring (see the
    | Focus Ring docs). The defaults meet WCAG 2.2 non-text contrast and follow
    | the OS "increase contrast" and forced-colours settings; override them here.
    |
    |   color          A CSS colour, or ['light' => '#…', 'dark' => '#…'].
    |   width          Thickness in pixels (1–8).
    |   offset         Gap between element and ring in pixels (-8–8; negative draws inside).
    |   high_contrast  'auto' follows the OS preference; 'always' uses the strong
    |                  black/white ring for everyone.
    |
    | Applied by @architectStyles. Invalid values are ignored and reported by
    | `php artisan architect:doctor`.
    |
    */
    'focus_ring' => [
        'color' => null,
        'width' => null,
        'offset' => null,
        'high_contrast' => 'auto',
    ],

    /*
    |--------------------------------------------------------------------------
    | Themes
    |--------------------------------------------------------------------------
    | Named visual themes beyond the built-in light and dark appearances: a set
    | of --arch-* custom properties each. Either the same properties for both
    | appearances, or separate ones:
    |
    |   'acme'  => ['--arch-color-primary' => '#7c3aed'],
    |   'plain' => ['label' => 'Plain', 'light' => [...], 'dark' => [...]],
    |
    | Which theme is used: Architect::useTheme('acme') for the request, else the
    | callback given to Architect::resolveThemeUsing(fn ($user) => ...), else the
    | `theme` in the TenantContext metadata, else `default_theme` below. Applied
    | by @architectStyles; <x-architect::theme name="acme"> scopes one to part of
    | a page. Only --arch-* names and plain CSS values are accepted; the rest is
    | ignored and reported by `php artisan architect:doctor`.
    |
    */
    'themes' => [],

    'default_theme' => null,

    'features' => [
        'tables' => true,
        'navigator' => true,
        'toolbar' => true,
        'stats' => true,
        'supersearch' => true,
        'forms' => true,
        'notifications' => true,
    ],

    /*
    |--------------------------------------------------------------------------
    | Import Subsystem
    |--------------------------------------------------------------------------
    | Database connection and table names for architect_import_batches.
    | Set 'connection' to null to use the default database connection.
    | Host apps using an existing table can override 'table' and 'items_table'
    | to point at their legacy tables and skip the package migration.
    */
    'import' => [
        'connection' => null,   // null = config('database.default')
        'table' => 'architect_import_batches',
        'items_table' => 'architect_import_batch_items',
    ],

    /*
    |--------------------------------------------------------------------------
    | Forms
    |--------------------------------------------------------------------------
    | 'discovery.paths' is scanned by `php artisan architect:forms:audit-keys`
    | for classes exposing a static definition(): ArchitectFormDefinition|
    | ArchitectWizardDefinition method, to detect duplicate form/wizard keys
    | project-wide. Defaults to app_path() when left empty.
    |
    | 'draft_ttl_days' controls how long CacheWizardDraftStore (the default
    | WizardDraftStore binding) retains an in-progress wizard's draft state.
    */
    'forms' => [
        'discovery' => [
            'paths' => [],
        ],
        'draft_ttl_days' => 7,
    ],

    /*
    |--------------------------------------------------------------------------
    | Doctor
    |--------------------------------------------------------------------------
    | 'discovery.paths' is scanned by `php artisan architect:doctor`'s
    | DefinitionInterfaceAuditor check for classes exposing a static
    | definition()/build() method across every subsystem (Table, Content,
    | Stats, Panels, Forms, Wizard, Toolbar, Supersearch, Navigator), to
    | verify each implements its required Provides*Definition marker
    | interface. Defaults to app_path() when left empty.
    */
    'doctor' => [
        'discovery' => [
            'paths' => [],
        ],
    ],

    'state' => [
        // Runtime persistence mode selected by architect:init.
        'mode' => 'localStorage',
        // Database connection for persisted user state. Null = default.
        'connection' => null,
        // Host-app migration generated by architect:init uses this table name.
        'table' => 'architect_user_states',
    ],

    /*
    |--------------------------------------------------------------------------
    | Tenancy
    |--------------------------------------------------------------------------
    | FQCN of the class implementing \Entelechy\Architect\Contracts\TenantResolver.
    | Defaults to NullTenantResolver (resolve() returns an empty, connection-less
    | TenantContext — single-tenant). Multi-tenant host apps implement their own
    | resolver returning a Tenancy\TenantContext: set ->identifier for row-level
    | scoping (models implementing Tenancy\Contracts\HasTenantScope), and/or
    | ->connection for database-per-tenant connection switching (e.g. bridging
    | stancl/tenancy's already-resolved tenant connection).
    |
    | 'discovery.paths' is scanned by `php artisan architect:doctor` for
    | AbstractEloquentDataModel subclasses that override baseQuery() without
    | calling parent::baseQuery() first — silently bypassing tenant scoping
    | and connection switching. Empty (the default) skips this check.
    */
    'tenant' => [
        'resolver' => NullTenantResolver::class,
        'discovery' => [
            'paths' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage Contracts
    |--------------------------------------------------------------------------
    | Named retention contracts for the DB-record lifecycle: Archived (existing
    | SoftDeletes, unchanged) -> Retired -> Cold Storage -> Purged. Disabled by
    | default — Cold Storage and Purge are destructive/irreversible, so this
    | must be an explicit, deliberate opt-in. Configure via
    | `php artisan architect:storage:init`; do not hand-edit `contracts` below.
    |
    | Each contract entry: ['archived' => '2 years', 'retired' => '1 year',
    | 'cold_storage' => '1 year']. A 'cold_storage' duration of null/absent
    | means "never auto-purge" for that contract. Exactly one contract must be
    | named by 'default_contract'.
    */
    'storage_contracts' => [
        'enabled' => false,
        'cold_disk' => null,
        'default_contract' => null,
        'contracts' => [],
        'ledger' => [
            'connection' => null, // null = config('database.default')
            'table' => 'architect_storage_ledger',
        ],
        'reference_doc' => [
            'enabled' => false, // generates docs/storage-contracts.html when true
        ],
        'discovery' => [
            // Required, no implicit default: FQCNs or PSR-4 directories that
            // `architect:storage:discover` scans for *Definition classes
            // (a static definition(): ArchitectTableDefinition method), used
            // to auto-infer FileUpload columns per model. Must be set
            // explicitly by the host app.
            'paths' => [],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | File Retention
    |--------------------------------------------------------------------------
    | Named retention contracts for uploaded/attached files, tracked by
    | last-accessed time rather than record age: Inactive -> Soft-deleted ->
    | Permanently removed (no Cold Storage stage for files). Disabled by
    | default. Configure via `php artisan architect:storage:init`.
    |
    | Each contract entry: ['inactive' => '1 year', 'purge' => '6 months'].
    | A 'purge' duration of null/absent means soft-deleted files persist
    | indefinitely (never auto-purged).
    */
    'file_retention' => [
        'enabled' => false,
        'default_contract' => null,
        'contracts' => [],
        'ledger' => [
            'connection' => null, // null = config('database.default')
            'table' => 'architect_uploads',
        ],
    ],
];
