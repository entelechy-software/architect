export function observeSortableMotion(sortables, duration = 150) {
    const media = typeof window !== 'undefined' && typeof window.matchMedia === 'function'
        ? window.matchMedia('(prefers-reduced-motion: reduce)')
        : null;
    const update = () => sortables.forEach((sortable) => sortable.option('animation', media?.matches ? 0 : duration));
    update();
    media?.addEventListener?.('change', update);

    return () => media?.removeEventListener?.('change', update);
}
