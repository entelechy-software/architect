/**
 * Entelechy Architect — package JS entry point.
 *
 * Exported function — host apps call this inside their own livewire:init.
 * Alpine is provided by Livewire auto-injection; never bundled here.
 *
 * Usage (Vite-bundled host app):
 *   import { registerArchitectComponents } from '../../packages/architect/resources/js/architect.js';
 *   document.addEventListener('livewire:init', () => {
 *       registerArchitectComponents(window.Alpine);
 *   });
 */
import flatpickr                        from 'flatpickr';
import flatpickrLocales                 from './generated/flatpickr-locales.mjs';
import { datePickerOptions, datePickerDialogOptions } from './components/datePickerOptions.js';
import { registerArchitectToolbar }     from './components/architectToolbar.js';
import { registerArchitectSupersearch } from './components/architectSupersearch.js';
import { registerModuleTabs }           from './components/moduleTabs.js';
import { registerModuleTable }          from './components/moduleTable.js';
import { registerArchitectChart }       from './components/architectChart.js';
import { registerStepperGuard }         from './components/stepperGuard.js';
import { registerToastStore }           from './components/toastStore.js';
import { registerArchitectForms }       from './components/architectForms.js';
import { registerDashboardEdit }        from './components/dashboardEdit.js';
import { registerArchitectPopover }     from './components/architectPopover.js';
import { registerArchitectProgress }    from './components/architectProgress.js';
import { registerArchitectScrollspy }   from './components/architectScrollspy.js';
import { registerArchitectPicture }     from './components/architectPicture.js';
import { registerArchitectSortable }    from './components/architectSortable.js';
import { registerArchitectKanban }      from './components/architectKanban.js';
import { registerArchitectTreeview }    from './components/architectTreeview.js';
import { registerArchitectCalendar }    from './components/architectCalendar.js';
import { registerArchitectContextMenu } from './components/architectContextMenu.js';
import { registerArchitectLiveRefresh } from './components/architectLiveRefresh.js';
import { registerArchitectResponsive }  from './components/architectResponsive.js';
import { registerArchitectTypedText }   from './components/architectTypedText.js';
import { registerArchitectDialog }      from './components/architectDialog.js';
import { registerArchitectCountUp }     from './components/architectCountUp.js';
import { registerArchitectQuickDock }   from './components/architectQuickDock.js';
import { registerArchitectClockInput }  from './components/architectClockInput.js';
import { registerArchitectReadOnly }    from './components/architectReadOnly.js';
import { registerArchitectSuggestText } from './components/architectSuggestText.js';
import { registerArchitectPathChoice }  from './components/architectPathChoice.js';
import { registerArchitectMentionText } from './components/architectMentionText.js';
import { registerArchitectTreeSelect }  from './components/architectTreeSelect.js';
import { registerArchitectDualListbox } from './components/architectDualListbox.js';
import { registerArchitectWindowedFeed } from './components/architectWindowedFeed.js';
import { registerArchitectVirtualTableRows } from './components/architectVirtualTableRows.js';
import { registerArchitectFixedTableColumns } from './components/architectFixedTableColumns.js';
import { registerArchitectSceneReel } from './components/architectSceneReel.js';
import { registerArchitectGuidePath } from './components/architectGuidePath.js';
import { registerArchitectResizableRegions } from './components/architectResizableRegions.js';
import { registerArchitectMessageScroller } from './components/architectMessageScroller.js';
import { registerArchitectDateCalendar } from './components/architectDateCalendar.js';
import { registerArchitectDrawer } from './components/architectDrawer.js';
import { registerArchitectToggleGroup } from './components/architectToggleGroup.js';
import { registerArchitectMenu } from './components/architectMenu.js';
import { registerArchitectCommand } from './components/architectCommand.js';
import { registerArchitectDatePicker } from './components/architectDatePicker.js';
import { registerArchitectSidebar } from './components/architectSidebar.js';
import { registerArchitectQuestionnaire } from './components/architectQuestionnaire.js';
import { registerArchitectNavigationMenu } from './components/architectNavigationMenu.js';
import { registerArchitectTerminal } from './components/architectTerminal.js';

export function registerArchitectComponents(Alpine) {
    registerArchitectToolbar(Alpine);
    registerArchitectSupersearch(Alpine);
    registerModuleTabs(Alpine);
    registerModuleTable(Alpine);
    registerArchitectChart(Alpine);
    registerStepperGuard(Alpine);
    registerToastStore(Alpine);
    registerArchitectForms(Alpine);
    registerDashboardEdit(Alpine);
    registerArchitectPopover(Alpine);
    registerArchitectProgress(Alpine);
    registerArchitectScrollspy(Alpine);
    registerArchitectPicture(Alpine);
    registerArchitectSortable(Alpine);
    registerArchitectKanban(Alpine);
    registerArchitectTreeview(Alpine);
    registerArchitectCalendar(Alpine);
    registerArchitectContextMenu(Alpine);
    registerArchitectLiveRefresh(Alpine);
    registerArchitectResponsive();
    registerArchitectTypedText(Alpine);
    registerArchitectDialog(Alpine);
    registerArchitectCountUp(Alpine);
    registerArchitectQuickDock(Alpine);
    registerArchitectClockInput(Alpine);
    registerArchitectReadOnly(Alpine);
    registerArchitectSuggestText(Alpine);
    registerArchitectPathChoice(Alpine);
    registerArchitectMentionText(Alpine);
    registerArchitectTreeSelect(Alpine);
    registerArchitectDualListbox(Alpine);
    registerArchitectWindowedFeed(Alpine);
    registerArchitectVirtualTableRows(Alpine);
    registerArchitectFixedTableColumns(Alpine);
    registerArchitectSceneReel(Alpine);
    registerArchitectGuidePath(Alpine);
    registerArchitectResizableRegions(Alpine);
    registerArchitectMessageScroller(Alpine);
    registerArchitectDateCalendar(Alpine);
    registerArchitectDrawer(Alpine);
    registerArchitectToggleGroup(Alpine);
    registerArchitectMenu(Alpine);
    registerArchitectCommand(Alpine);
    registerArchitectDatePicker(Alpine);
    registerArchitectSidebar(Alpine);
    registerArchitectQuestionnaire(Alpine);
    registerArchitectNavigationMenu(Alpine);
    registerArchitectTerminal(Alpine);
}

// Expose flatpickr globally so blade views can call flatpickr(...) directly.
if (typeof window !== 'undefined') {
    for (const [name, locale] of Object.entries(flatpickrLocales)) {
        if (!(name in flatpickr.l10ns)) flatpickr.l10ns[name] = locale;
    }
    window.flatpickr = flatpickr;
    // Spread into flatpickr options: the calendar on phones too, and above a modal <dialog> when inside one.
    window.architectDatePickerOptions = datePickerOptions;
    window.architectDatePickerDialogOptions = datePickerDialogOptions;
}

// IIFE auto-boot: when @architectScripts loads this as a plain <script>,
// ensure components are registered regardless of whether livewire:init has
// already fired (deferred script loaded after Livewire) or not yet.
if (typeof window !== 'undefined') {
    let registered = false;
    const boot = () => {
        if (!registered && window.Alpine) {
            registered = true;
            registerArchitectComponents(window.Alpine);
        }
    };
    document.addEventListener('livewire:init', boot);
    // Immediate fallback: if livewire:init already fired before this script ran,
    // Alpine is already available — register components now so the next
    // Livewire-driven Alpine initialisation picks them up.
    boot();
}
