/**
 * Swaps in a fallback image when a picture fails to load (a broken URL, a failed format, an offline CDN).
 *
 * Applied to the <img> of an <x-architect::picture> that was given a fallback. Every <source> is dropped so the
 * browser cannot pick another broken candidate, then the <img> is pointed at the fallback. The fallback is tried once:
 * if it also fails the image is left as it is, marked data-picture-state="error".
 */
export function architectPicture({ fallback }) {
    return {
        init() {
            const img = this.$el;
            this.mark(img, 'loading');

            img.addEventListener('load', () => this.mark(img, img.getAttribute('src') === fallback ? 'fallback' : 'loaded'));
            img.addEventListener('error', () => this.failed(img, fallback));

            // The image may have failed before Alpine started.
            if (img.complete && img.naturalWidth === 0 && img.currentSrc) this.failed(img, fallback);
            else if (img.complete && img.naturalWidth > 0) this.mark(img, 'loaded');
        },

        failed(img, url) {
            if (img.getAttribute('src') === url) {
                this.mark(img, 'error');
                return;
            }

            img.parentElement?.tagName === 'PICTURE' && img.parentElement.querySelectorAll('source').forEach((s) => s.remove());
            img.removeAttribute('srcset');
            img.removeAttribute('sizes');
            img.setAttribute('src', url);
        },

        mark(img, state) {
            img.dataset.pictureState = state;
        },
    };
}

export function registerArchitectPicture(Alpine) {
    Alpine.data('architectPicture', architectPicture);
}
