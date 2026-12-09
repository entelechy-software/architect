<?php

declare(strict_types=1);

namespace Entelechy\Architect\Tests\Toolbar;

use Entelechy\Architect\Tests\TestCase;
use Entelechy\Architect\Toolbar\ArchitectToolbarDefinition;
use Entelechy\Architect\Toolbar\Contracts\ProvidesToolbarDefinition;
use Entelechy\Architect\Toolbar\Items\ToolbarRadioGroup;
use Entelechy\Architect\Toolbar\Items\ToolbarSearch;
use Entelechy\Architect\Toolbar\Livewire\ToolbarEngine;
use Entelechy\Architect\Toolbar\ToolbarBuilder;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\Livewire;

final class ToolbarBindingTest extends TestCase
{
    public function test_generic_host_consumes_scoped_events_and_synchronizes_without_echo(): void
    {
        $toolbar = Livewire::test(ToolbarEngine::class, ['definitionClass' => GenericBoundToolbar::class]);
        $host = Livewire::test(GenericToolbarHost::class);
        $request = [];
        $toolbar->call('requestBoundState')
            ->assertDispatched('architect:toolbar:request-state', function ($event, $params) use (&$request) {
                $request = $params;

                return $params === ['toolbarKey' => 'generic-toolbar', 'boundTarget' => 'generic-target'];
            });

        $state = [];
        $host->dispatch('architect:toolbar:request-state', ...$request)
            ->assertDispatched('architect:toolbar:receive-state', function ($event, $params) use (&$state) {
                $state = $params;

                return $params === ['toolbarKey' => 'generic-toolbar', 'state' => ['search.query' => 'initial']];
            });
        $toolbar->dispatch('architect:toolbar:receive-state', ...$state)
            ->assertSet('searchValues.query', 'initial')
            ->assertNotDispatched('architect:toolbar:bound-changed');

        $change = [];
        $toolbar->call('setSearch', 'query', 'updated')
            ->assertDispatched('architect:toolbar:bound-changed', function ($event, $params) use (&$change) {
                $change = $params[0];

                return $change['toolbarKey'] === 'generic-toolbar'
                    && $change['boundTarget'] === 'generic-target'
                    && $change['state']['searchValues']['query'] === 'updated';
            });
        $host->dispatch('architect:toolbar:bound-changed', $change)
            ->assertSet('query', 'updated')
            ->assertDispatched('architect:toolbar:receive-state', toolbarKey: 'generic-toolbar', state: ['search.query' => 'updated']);

        foreach ([
            ['toolbarKey' => 'other-toolbar', 'boundTarget' => 'generic-target'],
            ['toolbarKey' => 'generic-toolbar', 'boundTarget' => 'other-target'],
        ] as $wrongScope) {
            $host->dispatch('architect:toolbar:request-state', ...$wrongScope)
                ->assertNotDispatched('architect:toolbar:receive-state');
            $host->dispatch('architect:toolbar:bound-changed', [
                ...$change, ...$wrongScope, 'state' => ['searchValues' => ['query' => 'wrong']],
            ])
                ->assertSet('query', 'updated')
                ->assertNotDispatched('architect:toolbar:receive-state');
        }
        $host->dispatch('architect:toolbar:bound-changed', [
            ...$change, 'state' => ['searchValues' => ['query' => ['invalid']]],
        ])->assertSet('query', 'updated')->assertNotDispatched('architect:toolbar:receive-state');
        $toolbar->dispatch('architect:toolbar:receive-state', toolbarKey: 'other-toolbar', state: ['search.query' => 'wrong'])
            ->assertSet('searchValues.query', 'updated')
            ->assertNotDispatched('architect:toolbar:bound-changed');
    }

    public function test_partial_host_pushes_keep_previously_bound_keys_authoritative(): void
    {
        Livewire::test(ToolbarEngine::class, ['definitionClass' => GenericBoundToolbar::class])
            ->dispatch('architect:toolbar:receive-state', toolbarKey: 'generic-toolbar', state: ['search.query' => 'host'])
            ->dispatch('architect:toolbar:receive-state', toolbarKey: 'generic-toolbar', state: ['radio.status' => 'active'])
            ->assertNotDispatched('architect:toolbar:bound-changed')
            ->call('loadFromUrl', ['search.query' => 'stale', 'radio.status' => 'inactive'])
            ->assertSet('searchValues.query', 'host')
            ->assertSet('radioValues.status', 'active');
    }

    public function test_unbound_toolbar_does_not_dispatch_binding_events(): void
    {
        Livewire::test(ToolbarEngine::class, ['definitionClass' => UnboundToolbar::class])
            ->call('requestBoundState')->assertNotDispatched('architect:toolbar:request-state')
            ->call('setSearch', 'query', 'hello')->assertNotDispatched('architect:toolbar:bound-changed');
    }
}

final class GenericBoundToolbar implements ProvidesToolbarDefinition
{
    public static function definition(): ArchitectToolbarDefinition
    {
        return ToolbarBuilder::make()->key('generic-toolbar')->bind('generic-target')
            ->item(ToolbarSearch::make('query'))
            ->item(ToolbarRadioGroup::make('status')->option('Active', 'active')->option('Inactive', 'inactive'))
            ->build();
    }
}

final class UnboundToolbar implements ProvidesToolbarDefinition
{
    public static function definition(): ArchitectToolbarDefinition
    {
        return ToolbarBuilder::make()->key('unbound')->item(ToolbarSearch::make('query'))->build();
    }
}

final class GenericToolbarHost extends Component
{
    public string $query = 'initial';

    #[On('architect:toolbar:request-state')]
    public function requestState(string $toolbarKey, string $boundTarget): void
    {
        if ($toolbarKey === 'generic-toolbar' && $boundTarget === 'generic-target') {
            $this->sendState();
        }
    }

    /** @param array<string, mixed> $payload */
    #[On('architect:toolbar:bound-changed')]
    public function receiveChange(array $payload): void
    {
        if (($payload['toolbarKey'] ?? null) !== 'generic-toolbar' || ($payload['boundTarget'] ?? null) !== 'generic-target') {
            return;
        }
        $query = $payload['state']['searchValues']['query'] ?? null;
        if (! is_string($query) || strlen($query) > 100) {
            return;
        }
        $this->query = $query;
        $this->sendState();
    }

    private function sendState(): void
    {
        $this->dispatch('architect:toolbar:receive-state', toolbarKey: 'generic-toolbar', state: ['search.query' => $this->query]);
    }

    public function render(): string
    {
        return '<div></div>';
    }
}
