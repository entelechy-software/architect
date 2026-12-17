{{-- Blocks placed straight into a page frame's content, with no wrapper of their own: the frame's gap spaces them. --}}
<!DOCTYPE html>
<html lang="en" data-theme="light">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Page frame - Architect workbench</title>
    @architectStyles
    <style>body { margin: 0; background: var(--arch-color-surface); color: var(--arch-color-text); }</style>
</head>
<body>
    <x-architect::page-frame gap="lg" padding="md" data-frame>
        <x-slot:header><x-architect::text tag="h1" size="2xl" weight="bold">Page frame</x-architect::text></x-slot:header>
        <x-architect::card data-block="summary">Summary</x-architect::card>
        <section class="arch-card" data-block="section">A plain section</section>
        <x-architect::card data-block="last">Last</x-architect::card>
    </x-architect::page-frame>
</body>
</html>
