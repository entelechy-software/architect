<?php

declare(strict_types=1);

namespace Entelechy\Architect\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static \Entelechy\Architect\Table\TableBuilder make(string $type)
 * @method static \Entelechy\Architect\Table\TableBuilder table()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder tabs()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder navTabs()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder pills()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder buttons()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder toolbar()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder stepper()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder sidebar()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder dropdown()
 * @method static \Entelechy\Architect\Navigator\NavigatorBuilder workspaceTabs(string $key)
 * @method static \Entelechy\Architect\Stats\StatBuilder stats()
 * @method static \Entelechy\Architect\Toolbar\ToolbarBuilder navToolbar()
 * @method static \Entelechy\Architect\Supersearch\SupersearchBuilder supersearch()
 * @method static \Entelechy\Architect\Persistence\Models\ArchitectUploads trackUpload(string $path, string $disk = 'public', ?string $contract = null)
 * @method static \Entelechy\Architect\Forms\FormBuilder form(string $key = 'default')
 * @method static \Entelechy\Architect\Forms\WizardBuilder wizard(string $key = 'wizard')
 * @method static \Entelechy\Architect\Forms\ControlRegistry controls()
 * @method static \Entelechy\Architect\Elemental\ContextMenu contextMenu(string $name)
 * @method static \Entelechy\Architect\Elemental\Picture picture(string $src)
 * @method static \Entelechy\Architect\Interactive\Calendar\CalendarBuilder calendar(string $model)
 * @method static \Entelechy\Architect\Insight\Explorer\ExplorerBuilder explorer(string $model)
 * @method static \Entelechy\Architect\Access\Roles\RoleRegistry roles()
 * @method static \Entelechy\Architect\Access\Governance\GovernanceRegistry governance()
 * @method static \Entelechy\Architect\Access\Consent\ConsentManager consent()
 * @method static \Entelechy\Architect\Access\Approvals\ApprovalService approvals()
 * @method static \Entelechy\Architect\Queues\QueueManager queues()
 * @method static \Entelechy\Architect\Webhooks\WebhookManager webhooks()
 * @method static void resolveRolesUsing(\Closure $resolver)
 * @method static void defineRolesUsing(\Closure $definitions)
 * @method static bool can(string $node)
 * @method static void useTheme(string $name)
 * @method static void resolveThemeUsing(\Closure $resolver)
 * @method static string|null activeTheme()
 * @method static \Entelechy\Architect\Interactive\Kanban\KanbanBuilder kanban(string $model)
 * @method static \Entelechy\Architect\Interactive\Sortable\SortableBuilder sortable(string $model)
 * @method static \Entelechy\Architect\Interactive\Treeview\TreeviewBuilder treeview(string $model)
 * @method static \Entelechy\Architect\Elemental\Popover popover(string $name)
 * @method static \Entelechy\Architect\Notifications\ProgressBuilder progress(string $key)
 *
 * @see \Entelechy\Architect\Architect
 */
class Architect extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return \Entelechy\Architect\Architect::class;
    }
}
