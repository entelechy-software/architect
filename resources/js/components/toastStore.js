/**
 * toastStore — Alpine store for architect toast notifications.
 *
 * Extracted from architectToast.js and generalised for the package.
 *
 * Usage (JS):
 *   window.architectToast.success('Member saved.')
 *   window.architectToast.error('Something went wrong.')
 *   window.architectToast.warning('Session expires soon.')
 *   window.architectToast.info('Audit trail is not yet available.', 'Audit Trail')
 *
 * Toasts are drawn by <livewire:architect-toast-manager />. Without it, they go to the Alpine store ('toasts'),
 * registered in architect.js inside livewire:init, for a host app that renders the store itself.
 * Livewire Engine dispatches the 'architect:toast' browser event,
 * which this store listens for.
 */

let _nextId = 1;

export function dispatch(type, message, title = '', opts = {}) {
    const timeout = opts.timeOut ?? 4000;
    const id = _nextId++;

    // <livewire:architect-toast-manager /> draws toasts from this event. Nothing in the package draws the store,
    // so the store is only the fallback for a host app that renders it without the toast manager.
    if (typeof document !== 'undefined' && document.querySelector('.arch-toast-container')) {
        window.dispatchEvent(new CustomEvent('architect:toast:show', {
            detail: {
                toast: {
                    message: title ? `${title}: ${message}` : message,
                    severity: type,
                    dismissAfter: timeout,
                    dismissible: true,
                },
            },
        }));
    } else if (window.Alpine && window.Alpine.store('toasts')) {
        window.Alpine.store('toasts').add({ id, type, message, title, timeout });
    } else {
        console.warn(`[architectToast] ${type}: ${message}`);
    }
}

const architectToast = {
    success: (message, title = '', opts = {}) => dispatch('success', message, title, opts),
    error:   (message, title = '', opts = {}) => dispatch('error',   message, title, opts),
    warning: (message, title = '', opts = {}) => dispatch('warning', message, title, opts),
    info:    (message, title = '', opts = {}) => dispatch('info',    message, title, opts),
};

window.architectToast = architectToast;

export function registerToastStore(Alpine) {
    Alpine.store('toasts', {
        items: [],

        add({ id, type, message, title = '', timeout = 4000 }) {
            this.items.push({ id, type, message, title, timeout });

            if (timeout > 0) {
                setTimeout(() => this.remove(id), timeout);
            }
        },

        remove(id) {
            this.items = this.items.filter(t => t.id !== id);
        },
    });

    // Listen for the 'architect:toast' browser event dispatched by Livewire Engine
    document.addEventListener('architect:toast', (e) => {
        if (!e.detail) return;
        const { message, type = 'info', timeout } = e.detail;
        dispatch(type, message, '', timeout !== undefined ? { timeOut: timeout } : {});
    });
}

export default architectToast;
