<?php

declare(strict_types=1);

namespace Entelechy\Architect;

use Entelechy\Architect\Access\Approvals\ApprovalService;
use Entelechy\Architect\Access\Consent\ConsentManager;
use Entelechy\Architect\Access\Governance\GovernanceRegistry;
use Entelechy\Architect\Access\Roles\RoleRegistry;
use Entelechy\Architect\Actions\ActionBuilder;
use Entelechy\Architect\Content\ContentBuilder;
use Entelechy\Architect\Contracts\PermissionResolver;
use Entelechy\Architect\Elemental\ContextMenu;
use Entelechy\Architect\Elemental\Picture;
use Entelechy\Architect\Elemental\Popover;
use Entelechy\Architect\Forms\ControlRegistry;
use Entelechy\Architect\Forms\FormBuilder;
use Entelechy\Architect\Forms\WizardBuilder;
use Entelechy\Architect\Insight\Explorer\ExplorerBuilder;
use Entelechy\Architect\Interactive\Calendar\CalendarBuilder;
use Entelechy\Architect\Interactive\Kanban\KanbanBuilder;
use Entelechy\Architect\Interactive\Sortable\SortableBuilder;
use Entelechy\Architect\Interactive\Treeview\TreeviewBuilder;
use Entelechy\Architect\Navigator\NavigatorBuilder;
use Entelechy\Architect\Notifications\NotificationBuilder;
use Entelechy\Architect\Notifications\ProgressBuilder;
use Entelechy\Architect\Panels\DashboardBuilder;
use Entelechy\Architect\Persistence\Models\ArchitectUploads;
use Entelechy\Architect\Queues\QueueManager;
use Entelechy\Architect\Stats\StatBuilder;
use Entelechy\Architect\Supersearch\SupersearchBuilder;
use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Support\Theme\Themes;
use Entelechy\Architect\Table\TableBuilder;
use Entelechy\Architect\Toolbar\ToolbarBuilder;
use Entelechy\Architect\Webhooks\WebhookManager;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;

/**
 * Unified entry point for the Architect framework.
 *
 * Architect consolidates the CRUD table engine and the navigation builder
 * into a single named concept. All elements are accessed via Architect::make()
 * with an element type, followed by chainable configuration methods.
 *
 * Usage:
 *
 *   // Table
 *   Architect::make('table')
 *       ->title('Committees')
 *       ->model(CommitteesTableModel::class)
 *       ->permissions(read: '...', create: '...', modify: '...', remove: '...')
 *       ->column(...)
 *       ->field(...)
 *       ->build()
 *
 *   // Navigator (all variants)
 *   Architect::make('navigator')->type('tabs')->style('page')->tab(...)->build()
 *   Architect::make('navigator')->type('tabs')->spa()->tab(...)->build()
 *   Architect::make('navigator')->type('sidebar')->tab(...)->build()
 *   Architect::make('navigator')->type('stepper')->step(...)->build()
 *   Architect::make('navigator')->type('workspace-tabs')->workspaceKey('advice-center')->pinnedTab(...)->build()
 *
 *   // Convenience alias for tables (returns TableBuilder with IDE type safety)
 *   Architect::table()->title(...)->build()
 */
final class Architect
{
    private function __construct() {}

    /**
     * Resolves the singleton instance bound in the container for the
     * Architect facade (see ArchitectServiceProvider::register()).
     * Architect holds no instance state — every real method is `public
     * static` — this exists purely so Illuminate\Support\Facades\Facade
     * can resolve *some* instance to dispatch calls onto, since the
     * container cannot call a private constructor via reflection.
     *
     * @internal
     */
    public static function instance(): self
    {
        return new self;
    }

    /**
     * Generic factory — dispatches to the correct builder based on $type.
     *
     * @param  string  $type  'table' | 'navigator' | 'stat'
     */
    public static function make(string $type): TableBuilder|NavigatorBuilder|StatBuilder
    {
        return match ($type) {
            'table' => TableBuilder::make(),
            'navigator' => NavigatorBuilder::make(),
            'stat' => StatBuilder::make(),
            default => throw new \InvalidArgumentException(
                "Unknown Architect element '{$type}'. Valid elements: table, navigator, stat."
            ),
        };
    }

    // ─── Convenience alias ─────────────────────────────────────────────────

    /**
     * Convenience alias for Architect::make('table').
     * Preferred when IDE type inference on TableBuilder is needed.
     */
    public static function table(): TableBuilder
    {
        return TableBuilder::make();
    }

    /**
     * Convenience alias for Architect::make('stat').
     * Call ->type('dashboard') for a full stats dashboard with date filter and sections,
     * or ->type('chart') / ->type('metrics') etc. for standalone section definitions.
     */
    public static function stats(): StatBuilder
    {
        return StatBuilder::make();
    }

    /**
     * Create a rich stateful Toolbar — supports buttons, radio groups,
     * dropdowns with toggles, badges, spacers, and (Phase 3) search.
     *
     * Usage:
     *   Architect::toolbar()
     *       ->key('my-toolbar')
     *       ->item(ToolbarButton::make('create')->label('New')->color('primary'))
     *       ->build();
     */
    public static function toolbar(): ToolbarBuilder
    {
        return ToolbarBuilder::make();
    }

    /**
     * Alias for the existing link-based Navigator toolbar (navigation buttons only).
     * Use Architect::toolbar() for the rich stateful toolbar.
     *
     * @deprecated Prefer named Architect::tabs(), Architect::pills(), etc. for navigation.
     */
    public static function navToolbar(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('toolbar');
    }

    /**
     * Start a tab-bar navigator (pill-button row by default; ->style('page') for an underline row).
     */
    public static function tabs(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('tabs');
    }

    /**
     * Alias for Architect::tabs().
     */
    public static function navTabs(): NavigatorBuilder
    {
        return self::tabs();
    }

    /**
     * Start a filled pill-button navigator.
     */
    public static function pills(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('pills');
    }

    /**
     * Start a button-group navigator (e.g. a List/Grid view-mode toggle).
     */
    public static function buttons(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('buttons');
    }

    /**
     * Start a numbered step-indicator navigator for multi-step wizards.
     */
    public static function stepper(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('stepper');
    }

    /**
     * Start a vertical left-rail sidebar navigator.
     */
    public static function sidebar(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('sidebar');
    }

    /**
     * Start a single-trigger dropdown menu navigator.
     */
    public static function dropdown(): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('dropdown');
    }

    /**
     * Start a full-width Livewire workspace-tabs navigator.
     *
     * @param  string  $key  Unique slug — used for localStorage persistence.
     */
    public static function workspaceTabs(string $key): NavigatorBuilder
    {
        return NavigatorBuilder::make()->type('workspace-tabs')->workspaceKey($key);
    }

    /**
     * Create an Architect Supersearch command-palette definition.
     *
     * Usage:
     *   Architect::supersearch()
     *       ->key('global')
     *       ->placeholder('Search or jump to…')
     *       ->shortcut('cmd+k')
     *       ->searchSet(MyNavSet::make())
     *       ->searchSet(ModelSearchSet::for(Member::class)->fields(['name']))
     *       ->build();
     */
    public static function supersearch(): SupersearchBuilder
    {
        return SupersearchBuilder::make();
    }

    /**
     * Create a standalone Architect form — fields, sections, and grids
     * rendered by the FormEngine Livewire component, independent of the
     * Table form panel.
     *
     * Usage:
     *   Architect::form('member')
     *       ->structure([TextField::make('name')->required()])
     *       ->saveUsing(fn (array $data) => Member::create($data))
     *       ->build();
     */
    public static function form(string $key = 'default'): FormBuilder
    {
        return FormBuilder::make($key);
    }

    /**
     * Create a standalone Architect content panel — read-only entries
     * rendered by the ContentEngine Livewire component, for record-detail
     * views independent of the Table form panel.
     *
     * Usage:
     *   Architect::content()
     *       ->record($member)
     *       ->structure([TextEntry::make('name'), IconEntry::make('status')])
     *       ->build();
     */
    public static function content(): ContentBuilder
    {
        return ContentBuilder::make();
    }

    /**
     * Create an ordered set of Architect actions.
     *
     * Usage:
     *   Architect::action('member-row-actions')
     *       ->add(EditMemberAction::class)
     *       ->add(DeleteMemberAction::class)
     *       ->build();
     */
    public static function action(string $key = 'default'): ActionBuilder
    {
        return ActionBuilder::make($key);
    }

    /**
     * Create an Architect dashboard — a grid of typed panel widgets.
     *
     * Usage:
     *   Architect::dashboard('home')
     *       ->panel(StatsPanel::make()->cards([...]), span: 12)
     *       ->panel(ChartPanel::make()->style('area'), span: 8)
     *       ->build();
     */
    public static function dashboard(string $key = 'main'): DashboardBuilder
    {
        return DashboardBuilder::make($key);
    }

    /**
     * Create a multi-step Architect wizard form.
     *
     * Usage:
     *   Architect::wizard('onboarding')
     *       ->step('Details', [TextField::make('name')])
     *       ->step('Preferences', [SelectField::make('role')])
     *       ->saveUsing(fn ($data) => User::create($data))
     *       ->completedRoute('dashboard')
     *       ->build();
     */
    public static function wizard(string $key = 'wizard'): WizardBuilder
    {
        return WizardBuilder::make($key);
    }

    /**
     * The Forms control registry — the catalog of every field type
     * (control) available to FormBuilder/WizardBuilder, seeded at boot
     * with every shipped Wave A-D control (see
     * ArchitectServiceProvider::registerControlLibrary()).
     *
     * Usage:
     *   Architect::controls()->get('currency');
     *   Architect::controls()->all();
     */
    public static function controls(): ControlRegistry
    {
        return app(ControlRegistry::class);
    }

    /**
     * Progress notification: report how far a long-running job has got to the person who started it.
     *
     * Usage (inside a queued job):
     *   Architect::progress('export-'.$id)->for($user)->label('Exporting…')->update(340, 1200)->send();
     *   Architect::progress('export-'.$id)->for($user)->complete('Export ready')->url($url, 'Download')->send();
     */
    public static function progress(string $key): ProgressBuilder
    {
        return ProgressBuilder::make($key);
    }

    /**
     * A list of records the user reorders by dragging, with the order saved to the record's own column.
     *
     * Usage:
     *   {{ Architect::sortable(Category::class)->orderColumn('sort_order')->label('name')
     *       ->scoped(fn ($query) => $query->where('parent_id', $parentId)) }}
     *
     * @param  class-string<Model>  $model
     */
    public static function sortable(string $model): SortableBuilder
    {
        return SortableBuilder::make($model);
    }

    /**
     * A board of records in columns; dragging a card to another column changes its group attribute.
     *
     * Usage:
     *   {{ Architect::kanban(Deal::class)->groupBy('stage')->column('lead', 'Lead')->column('won', 'Won')
     *       ->cardTitle('name')->onMove(fn ($deal, $stage) => $deal->update(['stage' => $stage])) }}
     *
     * @param  class-string<Model>  $model
     */
    public static function kanban(string $model): KanbanBuilder
    {
        return KanbanBuilder::make($model);
    }

    /**
     * A browsable tree of records that point at their parent through a self-referencing column.
     *
     * Usage:
     *   {{ Architect::treeview(Category::class)->parentColumn('parent_id')->label('name')
     *       ->onSelect(fn ($category) => redirect()->route('categories.show', $category)) }}
     *
     * @param  class-string<Model>  $model
     */
    public static function treeview(string $model): TreeviewBuilder
    {
        return TreeviewBuilder::make($model);
    }

    /**
     * A month, week or day calendar that plots records on the days they fall on.
     *
     * Usage:
     *   {{ Architect::calendar(Appointment::class)->dateColumn('scheduled_at')->view('week')
     *       ->eventTitle(fn ($appointment) => $appointment->member->name) }}
     *
     * @param  class-string<Model>|null  $model  Omit it and call events() to feed the calendar from a closure instead.
     */
    public static function calendar(?string $model = null): CalendarBuilder
    {
        return CalendarBuilder::make($model);
    }

    /**
     * A query builder for people with the right permission: they pick columns, filters, a sort and an optional summary,
     * inside the limits the developer sets.
     *
     * Usage:
     *   {{ Architect::explorer(Order::class)
     *       ->allowColumns(['id', 'status', 'total', 'customer.name' => 'Customer'])
     *       ->allowFilters(['status', 'total'])
     *       ->allowAggregates(['count', 'sum'])
     *       ->maxRows(5000)
     *       ->permission('reports.explore') }}
     *
     * @param  class-string<Model>  $model
     */
    public static function explorer(string $model): ExplorerBuilder
    {
        return ExplorerBuilder::make($model);
    }

    /**
     * Uses a named theme (defined in config('architect.themes')) for the rest of the current request.
     *
     * Usage:
     *   Architect::useTheme('acme');   // e.g. in middleware, once the tenant is known
     */
    public static function useTheme(string $name): void
    {
        app(Themes::class)->use($name);
    }

    /**
     * Chooses the theme from the signed-in user on every request: a column on the user, their tenant, a preference.
     * Return a defined theme's name, or null to fall through to the tenant and the default.
     *
     * Usage (AppServiceProvider::boot):
     *   Architect::resolveThemeUsing(fn (?Authenticatable $user) => $user?->theme);
     *
     * @param  \Closure(?Authenticatable): (string|null)  $resolver
     */
    public static function resolveThemeUsing(\Closure $resolver): void
    {
        app(Themes::class)->resolveUsing($resolver);
    }

    /**
     * Architect's roles: who holds which, and what they allow. See the Roles docs.
     *
     * Usage:
     *   Architect::roles()->hasRole($user, 'billing-admin');
     *   Architect::roles()->can($user, 'invoices.view');   // by roles alone
     */
    public static function roles(): RoleRegistry
    {
        return app(RoleRegistry::class);
    }

    /**
     * The governance policies: organisation-wide rules over table actions, by `resource.verb` pattern.
     *
     * Usage (AppServiceProvider::boot):
     *   Architect::governance()->define(
     *       GovernancePolicy::make('business-hours')->appliesTo('*.delete')->hours('09:00', '18:00')->exemptRoles('admin'),
     *   );
     */
    public static function governance(): GovernanceRegistry
    {
        return app(GovernanceRegistry::class);
    }

    /**
     * The consent ledger: define consent policies, record and withdraw consent, and ask who has agreed to what.
     *
     * Usage:
     *   Architect::consent()->has($member, 'marketing-emails');
     *   Architect::consent()->grant($member, 'marketing-emails');
     */
    public static function consent(): ConsentManager
    {
        return app(ConsentManager::class);
    }

    /**
     * Change requests held by `requiresApproval()` tables: list, approve, reject and cancel them from code.
     */
    public static function approvals(): ApprovalService
    {
        return app(ApprovalService::class);
    }

    /**
     * What Architect's queued work (exports, bulk actions, imports) needs from the request that started it: who it acts
     * for, and any context of your own (a tenant, a locale) to carry into the worker.
     *
     * Usage (AppServiceProvider::boot):
     *   Architect::queues()->captureUsing(fn () => ['tenant' => tenant('id')]);
     *   Architect::queues()->restoreUsing(fn (array $context) => tenancy()->initialize($context['tenant']));
     */
    public static function queues(): QueueManager
    {
        return app(QueueManager::class);
    }

    /**
     * Outbound webhooks: define endpoints, send events of your own, redeliver, and verify a signature you receive.
     *
     * Usage:
     *   Architect::webhooks()->define('billing', ['url' => '...', 'events' => ['invoices.*'], 'secret' => env('BILLING_SECRET')]);
     *   Architect::webhooks()->dispatch('invoice.paid', ['invoice' => 42]);
     */
    public static function webhooks(): WebhookManager
    {
        return app(WebhookManager::class);
    }

    /**
     * Says which roles a user holds, for every check. Return a list of role names (or null for none).
     *
     * Usage (AppServiceProvider::boot):
     *   Architect::resolveRolesUsing(fn (?Authenticatable $user) => $user?->team->roles->pluck('name'));
     *
     * @param  \Closure(?Authenticatable): mixed  $resolver
     */
    public static function resolveRolesUsing(\Closure $resolver): void
    {
        app(RoleRegistry::class)->resolveUsing($resolver);
    }

    /**
     * Supplies role definitions from code, for roles kept in a database. Return the same shape as
     * config('architect.roles.definitions'); a role named here replaces a config role of the same name.
     *
     * @param  \Closure(): array<string, mixed>  $definitions
     */
    public static function defineRolesUsing(\Closure $definitions): void
    {
        app(RoleRegistry::class)->defineUsing($definitions);
    }

    /**
     * Whether the signed-in user may use a permission node, by whatever PermissionResolver the application uses.
     *
     * Usage:
     *   if (Architect::can('invoices.export')) { ... }
     */
    public static function can(string $node): bool
    {
        return app(PermissionResolver::class)->can(ArchitectUser::current(), $node);
    }

    /** The name of the theme in force for this request, or null. */
    public static function activeTheme(): ?string
    {
        return app(Themes::class)->activeName();
    }

    /**
     * The items of a right-click / long-press menu; attach it with <x-architect::context-menu :menu="$menu">.
     *
     * Usage:
     *   $menu = Architect::contextMenu('file')->item('Rename', event: 'file:rename')->separator()->item('Delete', event: 'file:delete', color: 'danger');
     */
    public static function contextMenu(string $name): ContextMenu
    {
        return ContextMenu::make($name);
    }

    /**
     * A responsive image: a native <picture> with art-directed or format-negotiated sources and a fallback <img>.
     *
     * Usage:
     *   {{ Architect::picture('/img/hero.jpg')->alt('Dashboard')->dimensions(1200, 630)->lazy()
     *       ->source('/img/hero-small.webp', media: '(max-width: 640px)', type: 'image/webp') }}
     */
    public static function picture(string $src): Picture
    {
        return Picture::make($src);
    }

    /**
     * A popover: a small floating panel anchored to a trigger. Echo it in a Blade view.
     *
     * Usage:
     *   {{ Architect::popover('field-help')->trigger('icon')->placement('top')->content('Explains this field.') }}
     */
    public static function popover(string $name): Popover
    {
        return Popover::make($name);
    }

    /**
     * Fluent notification builder — for toast, alert, inbox, and announcement types.
     *
     * Usage:
     *   Architect::notification()->success('Record saved.')->send();         // toast
     *   Architect::notification()->as('alert')->warning('Action needed.')->send();
     *   Architect::notification()->as('announcement')->message('Down for maintenance.')->severity('warning')->send();
     */
    public static function notification(): NotificationBuilder
    {
        return new NotificationBuilder;
    }

    /**
     * Shorthand for a toast notification (default type).
     *
     * Usage:
     *   Architect::toast()->success('Saved!')->send();
     */
    public static function toast(): NotificationBuilder
    {
        return (new NotificationBuilder)->as('toast');
    }

    /**
     * Shorthand for an alert banner notification.
     *
     * Usage:
     *   Architect::alert()->warning('Please verify your email.')->send();
     */
    public static function alert(): NotificationBuilder
    {
        return (new NotificationBuilder)->as('alert');
    }

    /**
     * Shorthand for an inbox notification to a specific user.
     *
     * Usage:
     *   Architect::notify($user)->inbox('member.welcome', ['name' => $user->name])->send();
     */
    public static function notify(mixed $user): NotificationBuilder
    {
        return (new NotificationBuilder)->for($user);
    }

    /**
     * Shorthand for a persistent announcement banner.
     *
     * Usage:
     *   Architect::announce()->message('Scheduled maintenance tonight.')->severity('warning')->send();
     */
    public static function announce(): NotificationBuilder
    {
        return (new NotificationBuilder)->as('announcement');
    }

    /**
     * Register a standalone/orphan uploaded file with the File Retention
     * ledger (architect_uploads) — for files not attached to any Eloquent
     * model column. Falls back to config('architect.file_retention.default_contract')
     * when no contract is given.
     *
     * Usage:
     *   Architect::trackUpload($path, disk: 'uploads', contract: 'sensitive-files');
     */
    public static function trackUpload(string $path, string $disk = 'public', ?string $contract = null): ArchitectUploads
    {
        return ArchitectUploads::query()->create([
            'path' => $path,
            'disk' => $disk,
            'contract_key' => $contract ?? (string) config('architect.file_retention.default_contract'),
            'stage' => ArchitectUploads::STAGE_ACTIVE,
            'last_accessed_at' => now(),
        ]);
    }
}
