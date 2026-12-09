<x-architect::gap-group gap="md">
    <x-architect::flow-row justify="between">
        <h2>Workspace summary</h2>
        <x-architect::badge>Active</x-architect::badge>
    </x-architect::flow-row>
    <x-architect::cell-matrix :columns="1" :medium="2">
        <x-architect::card>Open tasks: 4</x-architect::card>
        <x-architect::card>Completed tasks: 8</x-architect::card>
    </x-architect::cell-matrix>
</x-architect::gap-group>
