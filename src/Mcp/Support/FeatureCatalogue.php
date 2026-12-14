<?php

declare(strict_types=1);

namespace Entelechy\Architect\Mcp\Support;

use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Roles\RoleRegistry;
use Entelechy\Architect\Actions\ActionBuilder;
use Entelechy\Architect\Content\ContentBuilder;
use Entelechy\Architect\Content\Contracts\ProvidesContentDefinition;
use Entelechy\Architect\Forms\Contracts\ProvidesFormDefinition;
use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Insight\Explorer\ExplorerBuilder;
use Entelechy\Architect\Interactive\Calendar\CalendarBuilder;
use Entelechy\Architect\Interactive\Kanban\KanbanBuilder;
use Entelechy\Architect\Interactive\Sortable\SortableBuilder;
use Entelechy\Architect\Interactive\Treeview\TreeviewBuilder;
use Entelechy\Architect\Interactive\WindowedFeed;
use Entelechy\Architect\Navigator\Contracts\ProvidesNavigatorDefinition;
use Entelechy\Architect\Navigator\NavigatorBuilder;
use Entelechy\Architect\Notifications\NotificationBuilder;
use Entelechy\Architect\Notifications\ProgressBuilder;
use Entelechy\Architect\Panels\Contracts\ProvidesDashboardDefinition;
use Entelechy\Architect\Panels\DashboardBuilder;
use Entelechy\Architect\Panels\Panels\ImageCarouselPanel;
use Entelechy\Architect\Panels\Panels\SceneReelPanel;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Stats\Contracts\ProvidesStatDefinition;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Supersearch\Contracts\ProvidesSupersearchDefinition;
use Entelechy\Architect\Supersearch\SupersearchBuilder;
use Entelechy\Architect\Support\Theme\Themes;
use Entelechy\Architect\Table\AbstractEloquentDataModel;
use Entelechy\Architect\Table\Column;
use Entelechy\Architect\Table\Contracts\ProvidesTableDefinition;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Tenancy\TenantContext;
use Entelechy\Architect\Toolbar\Contracts\ProvidesToolbarDefinition;
use Entelechy\Architect\Toolbar\ToolbarBuilder;
use Entelechy\Architect\Webhooks\WebhookManager;

/**
 * Curated map of the package's feature areas: what each is for, where it lives, which
 * `Architect::` factory starts it, its docs page(s) and config keys. Everything here is
 * checked against the real code by tests, so a rename shows up as a failing test instead
 * of a stale answer from the MCP server.
 */
final class FeatureCatalogue
{
    /**
     * @return array<string, array{
     *     title: string,
     *     summary: string,
     *     namespaces: list<string>,
     *     docs: list<string>,
     *     entry_points: list<string>,
     *     builders: list<class-string>,
     *     key_classes: list<class-string>,
     *     definition_contract: class-string|null,
     *     commands: list<string>,
     *     config: list<string>,
     *     notes: list<string>
     * }>
     */
    public static function areas(): array
    {
        return [
            'tables' => [
                'title' => 'CRUD tables',
                'summary' => 'Data tables with sorting, search, filters, configurable column order, grouped headers, merged adjacent body cells, multiple fixed columns per edge and page-local hierarchical rows, expandable nested detail views, virtualized read-only pages, configurable empty states, inline/slide-over/modal create & edit forms, row and bulk actions, archive/restore, export, CSV import, grouping, live refresh, approvals, queued work and webhooks.',
                'namespaces' => ['Table'],
                'docs' => ['architect-tables'],
                'entry_points' => ['make', 'table'],
                'builders' => [TableBuilder::class],
                'key_classes' => [Column::class, AbstractEloquentDataModel::class],
                'definition_contract' => ProvidesTableDefinition::class,
                'commands' => ['make:architect-table'],
                'config' => ['table', 'import', 'lookup_route', 'live_refresh'],
                'notes' => [
                    'A table lives in a definition class implementing ProvidesTableDefinition with a static definition(): ArchitectTableDefinition built via Architect::make(\'table\')…->build().',
                    'Persistence goes through an ArchitectDataModel; extend AbstractEloquentDataModel and implement modelClass() instead of implementing the interface by hand.',
                    'Create/edit forms are derived from ->column(Column::make()->type()->rules()); use ->field() only for form-only inputs.',
                    'Mount with <livewire:architect-engine definition-class="App\\…\\XTableDefinition" />.',
                ],
            ],
            'forms' => [
                'title' => 'Forms and wizards',
                'summary' => 'FormBuilder/WizardBuilder with a large registry of controls (see architect_list_fields), sections and grids, validation, conditional visibility, computed fields, autosave, drafts and multi-step branching.',
                'namespaces' => ['Forms'],
                'docs' => ['architect-forms', 'architect-form-controls'],
                'entry_points' => ['form', 'wizard', 'controls'],
                'builders' => [FormBuilder::class, WizardBuilder::class],
                'key_classes' => [ControlRegistry::class],
                'definition_contract' => ProvidesFormDefinition::class,
                'commands' => ['architect:forms:audit-keys'],
                'config' => ['forms'],
                'notes' => [
                    'FormBuilder::structure([...]) takes Field instances, Section::make() and Grid::make(); fields are created with SomeField::make(\'name\').',
                    'Use architect_list_fields to find the right control (each has a maturity: only Stable controls are production-ready).',
                    'Wizards implement ProvidesWizardDefinition and are mounted with <livewire:architect-wizard-engine />.',
                ],
            ],
            'content' => [
                'title' => 'Content / entries (read-only detail views)',
                'summary' => 'ContentBuilder lays out read-only record detail pages from entries such as text, images and icons.',
                'namespaces' => ['Content'],
                'docs' => ['architect-content'],
                'entry_points' => ['content'],
                'builders' => [ContentBuilder::class],
                'key_classes' => [],
                'definition_contract' => ProvidesContentDefinition::class,
                'commands' => [],
                'config' => [],
                'notes' => ['Mount with <livewire:architect-content-engine definition-class="…" />.'],
            ],
            'actions' => [
                'title' => 'Actions',
                'summary' => 'Two action systems: table row/header/bulk actions (Table\\Actions) and the standalone ActionEngine (Create, Edit, Delete, Replicate, Restore, Procedural…).',
                'namespaces' => ['Actions', 'Table\\Actions'],
                'docs' => ['architect-actions'],
                'entry_points' => ['action'],
                'builders' => [ActionBuilder::class],
                'key_classes' => [],
                'definition_contract' => null,
                'commands' => [],
                'config' => [],
                'notes' => ['Mount the ActionEngine with <livewire:architect-action-engine /> (see architect_list_components for its parameters).'],
            ],
            'navigation' => [
                'title' => 'Navigation, tabs and breadcrumbs',
                'summary' => 'NavigatorBuilder produces tabs, pills, buttons, stepper, sidebar, dropdown and workspace (SPA) tabs; breadcrumbs can be automatic.',
                'namespaces' => ['Navigator', 'Breadcrumbs'],
                'docs' => ['architect-navigation'],
                'entry_points' => ['navToolbar', 'tabs', 'navTabs', 'pills', 'buttons', 'stepper', 'sidebar', 'dropdown', 'workspaceTabs'],
                'builders' => [NavigatorBuilder::class],
                'key_classes' => [],
                'definition_contract' => ProvidesNavigatorDefinition::class,
                'commands' => [],
                'config' => [],
                'notes' => ['Workspace tabs mount with <livewire:architect-spa-tabs definition-class="…" /> / <livewire:architect-module-tabs definition-class="…" />.'],
            ],
            'stats' => [
                'title' => 'Stats dashboard',
                'summary' => 'Metric cards and date-range driven statistics.',
                'namespaces' => ['Stats'],
                'docs' => ['architect-stats'],
                'entry_points' => ['stats'],
                'builders' => [StatBuilder::class],
                'key_classes' => [],
                'definition_contract' => ProvidesStatDefinition::class,
                'commands' => [],
                'config' => [],
                'notes' => ['Mount with <livewire:architect-dashboard definition-class="…" /> (the stats engine).'],
            ],
            'toolbar' => [
                'title' => 'Toolbar',
                'summary' => 'Configurable toolbars of buttons, groups, dropdowns, search, badges and radio groups, with persistence.',
                'namespaces' => ['Toolbar'],
                'docs' => ['architect-toolbar'],
                'entry_points' => ['toolbar'],
                'builders' => [ToolbarBuilder::class],
                'key_classes' => [],
                'definition_contract' => ProvidesToolbarDefinition::class,
                'commands' => [],
                'config' => [],
                'notes' => ['Mount with <livewire:architect-toolbar definition-class="…" />.'],
            ],
            'supersearch' => [
                'title' => 'Supersearch (⌘K)',
                'summary' => 'Global command-palette search over models, navigation and forms, with actions and result cards.',
                'namespaces' => ['Supersearch'],
                'docs' => ['architect-supersearch'],
                'entry_points' => ['supersearch'],
                'builders' => [SupersearchBuilder::class],
                'key_classes' => [],
                'definition_contract' => ProvidesSupersearchDefinition::class,
                'commands' => [],
                'config' => [],
                'notes' => ['Mount with <livewire:architect-supersearch definition-class="…" />.'],
            ],
            'panels' => [
                'title' => 'Dashboards and panels',
                'summary' => 'DashboardBuilder composes chart, stats, embedded table, image carousel, arbitrary-content SceneReel and quick-form panels.',
                'namespaces' => ['Panels'],
                'docs' => ['architect-panels'],
                'entry_points' => ['dashboard'],
                'builders' => [DashboardBuilder::class],
                'key_classes' => [ImageCarouselPanel::class, SceneReelPanel::class],
                'definition_contract' => ProvidesDashboardDefinition::class,
                'commands' => [],
                'config' => [],
                'notes' => ['Mount with <livewire:architect-panel-engine definition-class="…" />.'],
            ],
            'notifications' => [
                'title' => 'Notifications, toasts, alerts and progress',
                'summary' => 'Toasts, alert banners, persistent notifications, announcements, trigger rules and long-running progress notifications.',
                'namespaces' => ['Notifications'],
                'docs' => ['architect-notifications'],
                'entry_points' => ['notification', 'toast', 'alert', 'notify', 'announce', 'progress'],
                'builders' => [NotificationBuilder::class, ProgressBuilder::class],
                'key_classes' => [],
                'definition_contract' => null,
                'commands' => [],
                'config' => ['toast', 'progress', 'notifications'],
                'notes' => ['Needs the toast/banner/centre Livewire components in your layout.'],
            ],
            'interactive' => [
                'title' => 'Interactive views and explorer',
                'summary' => 'Sortable lists, kanban boards, tree views, calendars, windowed feeds and a data explorer.',
                'namespaces' => ['Interactive', 'Insight'],
                'docs' => ['architect-treeview', 'architect-calendar', 'architect-windowed-feed'],
                'entry_points' => ['sortable', 'kanban', 'treeview', 'calendar', 'explorer'],
                'builders' => [SortableBuilder::class, KanbanBuilder::class, TreeviewBuilder::class, CalendarBuilder::class, ExplorerBuilder::class],
                'key_classes' => [WindowedFeed::class],
                'definition_contract' => null,
                'commands' => [],
                'config' => [],
                'notes' => [
                    'WindowedFeed::make(...) renders a stable-keyed virtual feed; see architect-windowed-feed.',
                    'Architect::calendar() takes a model, or no model plus events(Closure) for computed events; layers(), eventLayer()/eventIcon(), onDateDoubleClick(), timeFormat(), toolbarView()/layerViews() and the architect:calendar:refresh event are covered in architect-calendar.',
                    'Model-backed builders such as KanbanBuilder take an Eloquent model class argument (for example Architect::kanban(Task::class)); WindowedFeed takes an item snapshot and stable-key resolver.',
                    'Render with ->render() / {!! $builder !!} in Blade; the builder serialises itself into the Livewire component\'s payload.',
                    'KanbanBuilder::directionAwareKeyboard() opts into visual horizontal Alt+arrow moves in RTL; KanbanBoardField offers the same option. Defaults preserve column-order movement. Republish JavaScript and update published board views.',
                ],
            ],
            'access' => [
                'title' => 'Permissions, roles, governance, consent and approvals',
                'summary' => 'Permission nodes resolved by a PermissionResolver (allow-all, roles or Gate), named roles with wildcards/denies, governance policies, consent ledger and approval workflows.',
                'namespaces' => ['Access', 'Permissions', 'Contracts'],
                'docs' => ['concepts'],
                'entry_points' => ['roles', 'governance', 'consent', 'approvals', 'can', 'resolveRolesUsing', 'defineRolesUsing'],
                'builders' => [],
                'key_classes' => [RoleRegistry::class, GovernanceRegistry::class, ConsentManager::class, ApprovalService::class],
                'definition_contract' => null,
                'commands' => ['architect:doctor'],
                'config' => ['permissions', 'roles', 'governance', 'consent', 'auth_guard'],
                'notes' => [
                    'Roles only take effect when architect.permissions.resolver is RolePermissionResolver; architect:doctor reports that mismatch.',
                    'A leading ! in a role permission denies, and a denial beats any grant.',
                ],
            ],
            'tenancy' => [
                'title' => 'Multi-tenancy',
                'summary' => 'Tenant resolution and automatic tenant scoping of table queries and persisted state.',
                'namespaces' => ['Tenancy'],
                'docs' => ['architect-multi-tenancy'],
                'entry_points' => [],
                'builders' => [],
                'key_classes' => [TenantContext::class],
                'definition_contract' => null,
                'commands' => ['architect:init'],
                'config' => ['tenant', 'setup'],
                'notes' => ['A baseQuery() override must call parent::baseQuery() first or tenant scoping is lost (architect:doctor checks this).'],
            ],
            'integrations' => [
                'title' => 'Queues, exports and webhooks',
                'summary' => 'Queued bulk actions, imports and exports with progress notifications, and signed outbound webhooks with retry and delivery log.',
                'namespaces' => ['Queues', 'Webhooks', 'Table\\Export', 'Table\\Import'],
                'docs' => ['architect-tables'],
                'entry_points' => ['queues', 'webhooks'],
                'builders' => [],
                'key_classes' => [QueueManager::class, WebhookManager::class],
                'definition_contract' => null,
                'commands' => ['architect:exports:prune', 'architect:webhooks:list', 'architect:webhooks:retry', 'architect:webhooks:prune'],
                'config' => ['integrations', 'queues', 'webhooks', 'import'],
                'notes' => ['Requires the package migrations (architect_queued_exports, architect_webhook_deliveries …) — run php artisan migrate.'],
            ],
            'persistence' => [
                'title' => 'State persistence and storage contracts',
                'summary' => 'User UI state (filters, layouts) in localStorage or the database, plus storage contracts for uploaded files with retention sweeping.',
                'namespaces' => ['Persistence', 'Concerns'],
                'docs' => ['architect-storage-contracts'],
                'entry_points' => ['trackUpload'],
                'builders' => [],
                'key_classes' => [],
                'definition_contract' => null,
                'commands' => ['architect:init', 'architect:setup:status', 'architect:storage:init', 'architect:storage:discover', 'architect:storage:sweep'],
                'config' => ['state', 'setup', 'storage_contracts', 'file_retention'],
                'notes' => ['persistence_mode and tenancy_mode are locked after architect:init without --break-glass.'],
            ],
            'styling' => [
                'title' => 'Styling, themes and elemental UI',
                'summary' => 'Theme tokens (--arch-*), focus ring, animations, standalone composition primitives, context menus, popovers and pictures.',
                'namespaces' => ['Support\\Style', 'Support\\Theme', 'Elemental', 'View'],
                'docs' => ['architect-styling', 'architect-rendering'],
                'entry_points' => ['useTheme', 'resolveThemeUsing', 'activeTheme', 'contextMenu', 'picture', 'popover'],
                'builders' => [],
                'key_classes' => [Themes::class],
                'definition_contract' => null,
                'commands' => [],
                'config' => ['themes', 'default_theme', 'focus_ring', 'animations', 'asset_version'],
                'notes' => [
                    'Include @architectStyles in <head> and @architectScripts before </body>.',
                    'Compose standalone Blade views with <x-architect::rule-line>, <x-architect::flow-row>, <x-architect::cell-matrix>, <x-architect::gap-group> and <x-architect::page-frame>; see the styling guide.',
                    'Standalone <x-architect::modal> and <x-architect::slide-over> support opt-in native modal focus containment and background isolation via modal, opt-in Escape handling via escape-dismissable, and non-modal focus entry via manage-focus.',
                    'Slide-over position start/end follows inherited text direction; left/right remain physical edges. Republish package CSS after upgrading.',
                    'Metric count-up finishes immediately on reduced motion, including a preference change while animating; the package-wide motion audit is incomplete.',
                    'Sortable lists, interactive boards and the form board field disable drag animation under reduced motion and react to preference changes.',
                    'Scoped themes use dark values when the scope or an ancestor has data-theme="dark" or class dark; nested light inside a dark ancestor is not isolated.',
                ],
            ],
        ];
    }

    /** @return array<string, string> docs page slug => human title, in reading order */
    public static function docsPages(): array
    {
        return [
            'index' => 'Documentation home',
            'quick-start' => 'Quick start',
            'concepts' => 'Core concepts',
            'architect-rendering' => 'How rendering works',
            'architect-status' => 'Feature maturity',
            'architect-tables' => 'CRUD tables',
            'architect-navigation' => 'Navigation',
            'architect-stats' => 'Stats dashboard',
            'architect-toolbar' => 'Toolbar',
            'architect-supersearch' => 'Supersearch',
            'architect-forms' => 'Forms',
            'architect-form-controls' => 'Form controls',
            'architect-content' => 'Content / entries',
            'architect-actions' => 'Actions',
            'architect-panels' => 'Panels',
            'architect-treeview' => 'Tree views',
            'architect-calendar' => 'Calendars',
            'architect-windowed-feed' => 'Windowed feeds',
            'architect-notifications' => 'Notifications',
            'architect-storage-contracts' => 'Storage contracts',
            'architect-multi-tenancy' => 'Multi-tenancy',
            'architect-styling' => 'Styling guide',
            'architect-mcp' => 'MCP server',
            'architect-feature-matrix' => 'Feature matrix',
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::areas());
    }
}
