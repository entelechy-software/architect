<div class="arch-card">
    <div class="arch-card-body flex flex-wrap gap-2">
        @foreach (['success', 'info', 'warning', 'error'] as $severity)
            <button type="button" class="arch-btn arch-btn-outline-secondary" wire:click="raise('{{ $severity }}')">Show {{ $severity }} toast</button>
        @endforeach
        <button type="button" class="arch-btn arch-btn-outline-secondary" onclick="window.architectToast.success('Saved from JavaScript')">Show JavaScript toast</button>
    </div>
</div>
