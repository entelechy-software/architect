<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ?? 'Architect workbench' }}</title>
    @architectStyles
    @livewireStyles
    {{-- The package themes its components; the page itself is the host's, as here. --}}
    <style>body { margin: 0; background: var(--arch-color-surface); color: var(--arch-color-text); }</style>
    <script>
        // The theme follows the browser's colour scheme, so Playwright picks it with `colorScheme`.
        (function () {
            var dark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            document.documentElement.dataset.theme = dark ? 'dark' : 'light';
            document.documentElement.classList.toggle('dark', dark);
        }());
    </script>
</head>
<body>
    <x-architect::page-frame gap="lg" width="full" max-width="5xl" margin-x="auto" padding="md">
        <x-slot:header>
            <nav aria-label="Workbench pages">
                <x-architect::flow-row gap="md" align="center" wrap>
                    <x-architect::text tag="strong" weight="bold">Architect workbench</x-architect::text>
                    <x-architect::link href="/table">Table</x-architect::link>
                    <x-architect::link href="/table/slide-over">Slide-over table</x-architect::link>
                    <x-architect::link href="/form">Form</x-architect::link>
                    <x-architect::link href="/dashboard">Dashboard</x-architect::link>
                    <x-architect::link href="/toasts">Toasts</x-architect::link>
                </x-architect::flow-row>
            </nav>
        </x-slot:header>

        <main>
            <x-architect::gap-group gap="lg">
                <x-architect::text tag="h1" size="2xl" weight="bold">{{ $heading }}</x-architect::text>
                {{ $slot }}
            </x-architect::gap-group>
        </main>
    </x-architect::page-frame>

    <livewire:architect-toast-manager />
    @architectScripts
    @livewireScripts
</body>
</html>
