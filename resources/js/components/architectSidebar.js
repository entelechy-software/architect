/**
 * Sidebar layout state: whether the rail is collapsed to icons, optionally kept in localStorage.
 * Used by <x-architect::sidebar-layout>. The narrow-screen navigation is a drawer, so it needs nothing here.
 */
export function architectSidebar({ collapsed = false, storageKey = null, name = '' } = {}) {
    const read = () => {
        if (!storageKey) return null;
        try {
            const saved = window.localStorage.getItem(storageKey);

            return saved === 'true' ? true : saved === 'false' ? false : null;
        } catch {
            return null;
        }
    };

    return {
        collapsed,

        init() {
            // A saved choice wins over the default; storage can be unavailable, so it is only ever a preference.
            const saved = read();
            if (saved !== null) this.collapsed = saved;

            // Widening the window hides the narrow-screen drawer; close it so its modal state does not outlive it.
            if (name && typeof window.matchMedia === 'function') {
                const wide = window.matchMedia('(min-width: 768px)');
                const onChange = (event) => {
                    if (event.matches) window.dispatchEvent(new CustomEvent(`architect:drawer:close:sidebar-${name}`));
                };
                wide.addEventListener('change', onChange);
                this.stop = () => wide.removeEventListener('change', onChange);
            }
        },

        destroy() {
            this.stop?.();
        },

        toggle() {
            this.collapsed = !this.collapsed;
            if (!storageKey) return;
            try {
                window.localStorage.setItem(storageKey, String(this.collapsed));
            } catch {
                // Not persisted; the choice still applies to this page.
            }
        },
    };
}

export function registerArchitectSidebar(Alpine) {
    Alpine.data('architectSidebar', architectSidebar);
}
