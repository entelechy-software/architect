@component('workbench::layout', ['heading' => 'Dashboard', 'title' => 'Dashboard - Architect workbench'])
    <livewire:architect-dashboard :definition-class="\Workbench\App\Stats\SalesDashboard::class" />
@endcomponent
